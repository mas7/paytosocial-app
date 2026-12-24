<?php

use App\Modules\Publishing\Actions\PublishTarget;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookIntegration;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakePublisher;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
});

function targetFor(Channel $channel): PublishingTarget
{
    $post = Post::factory()->forChannel($channel)->create(['workspace_id' => $channel->workspace_id, 'content' => 'Fresh bread at 7']);

    return $post->targets()->sole();
}

function fakeRotatingRefresh(): RefreshesSocialTokens
{
    return new class implements RefreshesSocialTokens
    {
        public int $calls = 0;

        public function refresh(TokenSet $tokens): TokenSet
        {
            $this->calls++;

            return new TokenSet('rotated-token', 'rotated-refresh', CarbonImmutable::now()->addHours(2), null);
        }
    };
}

it('publishes a channel that has its own token with that token', function () {
    $channel = Channel::factory()
        ->connected(['access_token' => 'user-token'], ['access_token' => 'page-token'])
        ->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'facebook']);
    $target = targetFor($channel);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['facebook' => $publisher = FakePublisher::publishing()]));

    app(PublishTarget::class)->execute($target->id);

    expect($publisher->calls)->toHaveCount(1)
        ->and($publisher->calls[0]['channel']->accessToken())->toBe('page-token')
        ->and($publisher->calls[0]['channel']->hasOwnToken)->toBeTrue()
        ->and($publisher->calls[0]['channel']->externalId)->toBe(ChannelOfficial::query()->findOrFail($channel->id)->external_id)
        ->and($target->fresh()->status)->toBe(PublishingTargetStatus::Published);
});

it('publishes a channel without its own token with its login\'s token', function () {
    $channel = Channel::factory()
        ->connected(['access_token' => 'login-token', 'access_token_expires_at' => now()->addHour()])
        ->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    $target = targetFor($channel);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        refreshProviders: ['twitter' => $refresh = fakeRotatingRefresh()],
        publisherProviders: ['twitter' => $publisher = FakePublisher::publishing()],
    ));

    app(PublishTarget::class)->execute($target->id);

    expect($publisher->calls[0]['channel']->accessToken())->toBe('login-token')
        ->and($refresh->calls)->toBe(0);
});

it('refreshes the login\'s token first when it expires within five minutes', function () {
    $channel = Channel::factory()
        ->connected(['access_token' => 'old-token', 'refresh_token' => 'refresh-token', 'access_token_expires_at' => now()->addMinutes(4)])
        ->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    $target = targetFor($channel);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        refreshProviders: ['twitter' => $refresh = fakeRotatingRefresh()],
        publisherProviders: ['twitter' => $publisher = FakePublisher::publishing()],
    ));

    app(PublishTarget::class)->execute($target->id);

    $connection = SocialConnection::query()->findOrFail(ChannelOfficial::query()->findOrFail($channel->id)->connection_id);
    expect($refresh->calls)->toBe(1)
        ->and($publisher->calls[0]['channel']->accessToken())->toBe('rotated-token')
        ->and($connection->access_token)->toBe('rotated-token')
        ->and($target->fresh()->status)->toBe(PublishingTargetStatus::Published);
});

it('fails a target without calling the provider when its channel cannot be published to, with a code for why', function (Closure $breakChannel, string $code, ?string $mentions) {
    $channel = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter', 'name' => 'Corner Bakery']);
    $target = targetFor($channel);
    $breakChannel($channel);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['twitter' => $publisher = FakePublisher::publishing()]));

    app(PublishTarget::class)->execute($target->id);

    expect($publisher->calls)->toBe([])
        ->and($target->fresh()->status)->toBe(PublishingTargetStatus::Failed)
        ->and($target->fresh()->error_code)->toBe($code);
    if ($mentions !== null) {
        expect($target->fresh()->error_message)->toContain($mentions);
    }
})->with([
    'removed channel' => [fn (Channel $channel) => $channel->delete(), 'ACCOUNT_DISCONNECTED', null],
    'login needs reconnecting' => [fn (Channel $channel) => SocialConnection::query()->whereKey(ChannelOfficial::query()->findOrFail($channel->id)->connection_id)->update(['status' => 'needs_reconnect']), 'CHANNEL_NEEDS_RECONNECT', 'Reconnect'],
    'channel needs reconnecting' => [fn (Channel $channel) => $channel->update(['status' => 'needs_reconnect']), 'CHANNEL_NEEDS_RECONNECT', 'Corner Bakery needs reconnecting'],
    'channel lost access' => [fn (Channel $channel) => $channel->update(['status' => 'lost_access']), 'CHANNEL_LOST_ACCESS', 'PayToSocial no longer has access to Corner Bakery. Check its permissions on Twitter / X'],
    'lost access and login needs reconnecting' => [function (Channel $channel) {
        $channel->update(['status' => 'lost_access']);
        SocialConnection::query()->whereKey(ChannelOfficial::query()->findOrFail($channel->id)->connection_id)->update(['status' => 'needs_reconnect']);
    }, 'CHANNEL_LOST_ACCESS', 'Corner Bakery'],
    'removed and lost access' => [function (Channel $channel) {
        $channel->update(['status' => 'lost_access']);
        $channel->delete();
    }, 'ACCOUNT_DISCONNECTED', null],
]);

/** Graph answers the Page feed with the given responses in turn and lists the Page with a fresh token. */
function fakeGraph(array $feedResponses): void
{
    $feed = Http::sequence();
    foreach ($feedResponses as $response) {
        $feed->pushResponse($response);
    }

    Http::fake([
        'graph.facebook.com/v21.0/page-1/feed' => $feed,
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Corner Bakery', 'access_token' => 'fresh-page-token', 'tasks' => ['CREATE_CONTENT']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
    ]);
}

describe('a rejected Facebook Page token', function () {
    beforeEach(function () {
        config(['services.social.facebook' => ['app_id' => 'facebook-app', 'app_secret' => 'facebook-secret', 'redirect_uri' => 'https://app.test/callback']]);
        app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
            publisherProviders: ['facebook' => new FacebookIntegration],
            destinationProviders: ['facebook' => new FacebookIntegration],
        ));
        $this->channel = Channel::factory()
            ->connected(['provider' => 'facebook_login', 'access_token' => 'user-token'], ['external_id' => 'page-1', 'access_token' => 'stale-page-token'])
            ->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'facebook']);
        $this->target = targetFor($this->channel);
        Http::preventStrayRequests();
    });

    it('is fetched again with the login token, saved, and the publish retried once', function () {
        fakeGraph([
            Http::response(['error' => ['code' => 190, 'message' => 'Error validating access token']], 400),
            Http::response(['id' => 'page-1_post-9']),
        ]);

        app(PublishTarget::class)->execute($this->target->id);

        $feedCalls = collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/page-1/feed'))->values();
        expect($feedCalls)->toHaveCount(2)
            ->and($feedCalls[0][0]->header('Authorization'))->toBe(['Bearer stale-page-token'])
            ->and($feedCalls[1][0]->header('Authorization'))->toBe(['Bearer fresh-page-token'])
            ->and(ChannelOfficial::query()->findOrFail($this->channel->id)->access_token)->toBe('fresh-page-token')
            ->and($this->target->fresh()->status)->toBe(PublishingTargetStatus::Published)
            ->and($this->target->fresh()->external_post_id)->toBe('page-1_post-9');
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/me/accounts')
            && $request->hasHeader('Authorization', 'Bearer user-token'));
    });

    it('fails the target after the retry is rejected too', function () {
        fakeGraph([
            Http::response(['error' => ['code' => 190]], 400),
            Http::response(['error' => ['code' => 190]], 400),
            Http::response(['id' => 'never-reached']),
        ]);

        app(PublishTarget::class)->execute($this->target->id);

        $feedCalls = collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/page-1/feed'));
        expect($feedCalls)->toHaveCount(2)
            ->and($this->target->fresh()->status)->toBe(PublishingTargetStatus::Failed)
            ->and($this->target->fresh()->error_code)->toBe('PLATFORM_AUTHENTICATION_EXPIRED');
    });
});

it('gives Publishing the login route, so Instagram Login channels publish on graph.instagram.com', function () {
    $login = SocialConnection::factory()->create(['workspace_id' => $this->owner->workspace_id, 'provider' => 'instagram_login', 'access_token' => 'ig-login-token']);
    $viaInstagram = Channel::factory()->viaConnection($login)->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'instagram']);
    $viaFacebook = Channel::factory()
        ->connected(['provider' => 'facebook_login', 'access_token' => 'user-token'], ['access_token' => 'page-token'])
        ->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'instagram']);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['instagram' => $publisher = FakePublisher::publishing()]));

    app(PublishTarget::class)->execute(targetFor($viaInstagram)->id);
    app(PublishTarget::class)->execute(targetFor($viaFacebook)->id);

    expect($publisher->calls[0]['channel']->route)->toBe(ConnectionProvider::InstagramLogin)
        ->and($publisher->calls[0]['channel']->accessToken())->toBe('ig-login-token')
        ->and($publisher->calls[0]['channel']->hasOwnToken)->toBeFalse()
        ->and($publisher->calls[1]['channel']->route)->toBe(ConnectionProvider::FacebookLogin)
        ->and($publisher->calls[1]['channel']->accessToken())->toBe('page-token');
});

it('renews an expiring Instagram Login token before publishing, though it has no refresh token', function () {
    $login = SocialConnection::factory()->create(['workspace_id' => $this->owner->workspace_id, 'provider' => 'instagram_login', 'access_token' => 'ig-old', 'refresh_token' => null, 'access_token_expires_at' => now()->addMinutes(3)]);
    $channel = Channel::factory()->viaConnection($login)->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'instagram']);
    $target = targetFor($channel);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        refreshProviders: ['instagram_login' => $refresh = fakeRotatingRefresh()],
        publisherProviders: ['instagram' => $publisher = FakePublisher::publishing()],
    ));

    app(PublishTarget::class)->execute($target->id);

    expect($refresh->calls)->toBe(1)
        ->and($publisher->calls[0]['channel']->accessToken())->toBe('rotated-token')
        ->and($target->fresh()->status)->toBe(PublishingTargetStatus::Published);
});
