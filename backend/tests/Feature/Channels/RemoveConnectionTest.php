<?php

use App\Modules\Publishing\Actions\PublishTarget;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Actions\AddChannels;
use App\Modules\SocialAccounts\Actions\BeginSocialOAuth;
use App\Modules\SocialAccounts\Actions\RederiveChannelToken;
use App\Modules\SocialAccounts\Actions\RemoveChannel;
use App\Modules\SocialAccounts\Actions\RemoveConnection;
use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Jobs\RefreshConnectionTokenJob;
use App\Modules\SocialAccounts\Jobs\SyncConnectionChannelsJob;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Models\WebhookDelivery;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\Support\FakeHostResolver;
use Tests\Support\FakePublisher;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    OAuthBrowser::use($this);
    config(['paytosocial.frontend_url' => 'https://app.paytosocial.test']);
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
    }
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->login = SocialConnection::factory()->create([
        'workspace_id' => $this->member->workspace_id,
        'provider' => 'facebook_login',
        'remote_user_id' => 'fb-user-1',
        'access_token' => 'user-secret',
        'refresh_token' => 'refresh-secret',
        'refresh_token_expires_at' => now()->addMonth(),
        'scopes' => ['pages_show_list', 'old_grant'],
    ]);
    $this->pageOne = Channel::factory()->viaConnection($this->login, ['external_id' => 'page-1', 'access_token' => 'page-1-secret', 'token_expires_at' => now()->addMonth()])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'name' => 'Corner Bakery']);
    $this->pageTwo = Channel::factory()->viaConnection($this->login, ['external_id' => 'page-2', 'access_token' => 'page-2-secret'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);
    $this->instagram = Channel::factory()->viaConnection($this->login, ['external_id' => 'ig-1', 'access_token' => 'ig-secret'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram']);
    $this->removedEarlier = Channel::factory()->viaConnection($this->login, ['external_id' => 'page-3'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);
    $this->removedEarlier->delete();
    ChannelOfficial::query()->whereKey($this->removedEarlier->id)->update(['access_token' => 'page-3-secret']);
    PlatformSetting::query()->create(['platform' => 'instagram', 'enabled' => false]);
});

function removeLogin(WorkspaceMember $member, SocialConnection $connection): TestResponse
{
    return test()->actingAs($member->user)->deleteJson("/api/v1/workspaces/{$member->workspace_id}/connections/{$connection->id}");
}

function scheduledPostTo(Channel ...$channels): Post
{
    $factory = Post::factory();
    foreach ($channels as $channel) {
        $factory = $factory->forChannel($channel);
    }

    return $factory->create(['workspace_id' => $channels[0]->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addDay()]);
}

/** Graph for the same Facebook user signing in again, reaching Page One with a fresh Page token. */
function returningFacebookUserFakes(): array
{
    return [
        'graph.facebook.com/v21.0/oauth/access_token*' => ['access_token' => 'new-user-token', 'expires_in' => 5184000],
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Corner Bakery', 'access_token' => 'fresh-page-1-token', 'tasks' => ['CREATE_CONTENT']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
        'graph.facebook.com/v21.0/me*' => ['id' => 'fb-user-1', 'name' => 'Dana Rivera', 'picture' => ['data' => ['url' => 'https://cdn.test/dana.jpg']]],
        'graph.facebook.com/v21.0/debug_token*' => ['data' => ['scopes' => ['pages_show_list', 'pages_manage_posts']]],
    ];
}

function signInAgain(WorkspaceMember $member, string $platform, array $fakes): TestResponse
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($fakes);
    $state = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::from($platform), OAuthBrowser::TOKEN)['state'];

    return test()->get("/api/v1/social-accounts/oauth/{$platform}/callback?state={$state}&code=authorization-code");
}

it('removes the login and every channel on it, cancelling their scheduled posts', function () {
    Event::fake([ChannelRemoved::class]);
    $other = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
    $shared = scheduledPostTo($this->pageOne, $other);
    $instagramOnly = scheduledPostTo($this->instagram);
    $published = Post::factory()->forChannel($this->pageOne, ['status' => 'published', 'published_at' => now()->subDay()])
        ->create(['workspace_id' => $this->member->workspace_id, 'status' => 'published']);

    removeLogin($this->member, $this->login)
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.removed_channels', 3)
        ->assertJsonPath('data.cancelled_posts', 2);

    foreach ([$this->pageOne, $this->pageTwo, $this->instagram] as $channel) {
        expect($channel->fresh()->trashed())->toBeTrue();
    }
    $target = PublishingTarget::query()->with('channel')->where('post_id', $published->id)->sole();
    expect($shared->targets()->pluck('channel_id')->all())->toBe([$other->id])
        ->and($instagramOnly->fresh()->status)->toBe(PostStatus::Draft)
        ->and(SocialConnection::query()->find($this->login->id))->toBeNull()
        ->and(SocialConnection::withTrashed()->find($this->login->id)->deleted_at)->not->toBeNull()
        ->and(ChannelOfficial::query()->where('connection_id', $this->login->id)->count())->toBe(4)
        ->and($target->channel->name)->toBe('Corner Bakery')
        ->and($target->channel->platform)->toBe(SocialPlatform::Facebook)
        ->and($other->fresh()->trashed())->toBeFalse();
    Event::assertDispatchedTimes(ChannelRemoved::class, 3);

    removeLogin($this->member, $this->login)->assertNotFound();
});

it('queues one account.disconnected webhook per removed channel', function () {
    FakeHostResolver::install();
    Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
    Webhook::factory()->create(['workspace_id' => $this->member->workspace_id, 'url' => 'https://hooks.example.com/in']);

    removeLogin($this->member, $this->login)->assertOk();

    $removed = WebhookDelivery::query()->get()
        ->filter(fn (WebhookDelivery $delivery): bool => $delivery->event_type->value === 'account.disconnected')
        ->map(fn (WebhookDelivery $delivery): string => json_decode($delivery->payload, true)['data']['channel_id'])
        ->sort()->values()->all();
    expect($removed)->toBe(collect([$this->pageOne->id, $this->pageTwo->id, $this->instagram->id])->sort()->values()->all());
});

it('wipes every token of the login and of its channels', function () {
    removeLogin($this->member, $this->login)->assertOk();

    $connection = DB::table('social_connections')->where('id', $this->login->id)->first();
    $officials = DB::table('channel_official')->where('connection_id', $this->login->id)->get();
    expect($connection->access_token)->toBeNull()
        ->and($connection->refresh_token)->toBeNull()
        ->and($connection->access_token_expires_at)->toBeNull()
        ->and($connection->refresh_token_expires_at)->toBeNull()
        ->and($officials)->toHaveCount(4);
    $officials->each(fn (object $official) => expect($official->access_token)->toBeNull()->and($official->token_expires_at)->toBeNull());
});

it('never hands a removed login\'s empty token to a provider', function () {
    removeLogin($this->member, $this->login)->assertOk();

    expect(fn () => SocialConnection::withTrashed()->findOrFail($this->login->id)->credentials())->toThrow(AuthenticationExpired::class);
});

it('makes a removed login unusable', function () {
    Http::preventStrayRequests();
    Queue::fake();
    removeLogin($this->member, $this->login)->assertOk();
    $workspace = "/api/v1/workspaces/{$this->member->workspace_id}";
    DB::table('social_connections')->where('id', $this->login->id)->update(['access_token' => encrypt('expiring', false), 'refresh_token' => encrypt('refresh', false), 'access_token_expires_at' => now()->addMinute()]);

    $this->actingAs($this->member->user)->getJson("{$workspace}/connections")->assertOk()->assertJsonCount(0, 'data.connections');
    $this->actingAs($this->member->user)->getJson("{$workspace}/connections/{$this->login->id}/destinations?platform=facebook")->assertNotFound();
    $this->actingAs($this->member->user)->postJson("{$workspace}/connections/{$this->login->id}/channels", ['platform' => 'facebook', 'external_ids' => ['page-1']])->assertNotFound();
    $this->actingAs($this->member->user)->postJson("{$workspace}/connections/{$this->login->id}/refresh")->assertNotFound();
    $this->actingAs($this->member->user)->postJson("{$workspace}/social-accounts/oauth/facebook", ['connection' => $this->login->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['connection'], 'error.details.errors');
    Artisan::call('social-accounts:dispatch-token-refreshes');
    $this->pageOne->restore();
    Artisan::call('social-accounts:dispatch-channel-syncs');

    Http::assertNothingSent();
    Queue::assertNotPushed(RefreshConnectionTokenJob::class);
    Queue::assertNotPushed(SyncConnectionChannelsJob::class);
});

it('fails a publish to a channel still on a removed login without calling the provider', function () {
    removeLogin($this->member, $this->login)->assertOk();
    $this->pageOne->restore();
    $target = Post::factory()->forChannel($this->pageOne)->create(['workspace_id' => $this->member->workspace_id])->targets()->sole();
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['facebook' => $publisher = FakePublisher::publishing()]));

    app(PublishTarget::class)->execute($target->id);

    expect($publisher->calls)->toBe([])
        ->and($target->fresh()->status)->toBe(PublishingTargetStatus::Failed)
        ->and($target->fresh()->error_code)->toBe('ACCOUNT_DISCONNECTED');
});

it('restores the same login and, once picked, the same channel when the same Facebook user connects again', function () {
    $published = Post::factory()->forChannel($this->pageOne, ['status' => 'published', 'published_at' => now()->subDay()])
        ->create(['workspace_id' => $this->member->workspace_id, 'status' => 'published']);
    removeLogin($this->member, $this->login)->assertOk();

    signInAgain($this->member, 'facebook', returningFacebookUserFakes())
        ->assertRedirect("https://app.paytosocial.test/dashboard/accounts/add?connection={$this->login->id}&platform=facebook");

    $restored = SocialConnection::query()->findOrFail($this->login->id);
    expect($restored->deleted_at)->toBeNull()
        ->and($restored->status)->toBe(ConnectionStatus::Active)
        ->and($restored->access_token)->toBe('new-user-token')
        ->and(DB::table('social_connections')->where('id', $this->login->id)->value('access_token'))->not->toBe('new-user-token')
        ->and($restored->scopes)->toBe(['pages_show_list', 'pages_manage_posts'])
        ->and(SocialConnection::withTrashed()->where('workspace_id', $this->member->workspace_id)->where('provider', 'facebook_login')->where('remote_user_id', 'fb-user-1')->count())->toBe(1)
        ->and($this->pageOne->fresh()->trashed())->toBeTrue();

    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->login->id}/channels", ['platform' => 'facebook', 'external_ids' => ['page-1']])
        ->assertCreated()
        ->assertJsonPath('data.channels.0.id', $this->pageOne->id);

    $official = ChannelOfficial::query()->findOrFail($this->pageOne->id);
    expect($this->pageOne->fresh()->trashed())->toBeFalse()
        ->and($official->access_token)->toBe('fresh-page-1-token')
        ->and($official->connection_id)->toBe($this->login->id)
        ->and($published->targets()->sole()->channel_id)->toBe($this->pageOne->id)
        ->and(ChannelOfficial::query()->where('workspace_id', $this->member->workspace_id)->where('platform', 'facebook')->where('external_id', 'page-1')->count())->toBe(1)
        ->and(Channel::withTrashed()->where('workspace_id', $this->member->workspace_id)->where('name', 'Corner Bakery')->count())->toBe(1);
});

it('restores an X login and its one channel with the same id', function () {
    $case = ProviderDataset::all()['twitter'];
    $fakes = [...$case['oauth_fakes'], ...$case['destination_fakes']];
    signInAgain($this->member, 'twitter', $fakes)->assertRedirect('https://app.paytosocial.test/dashboard/accounts?connected=twitter');
    $login = SocialConnection::query()->where('provider', 'x')->sole();
    $channel = Channel::query()->where('platform', 'twitter')->sole();

    removeLogin($this->member, $login)->assertOk()->assertJsonPath('data.removed_channels', 1);
    signInAgain($this->member, 'twitter', $fakes)->assertRedirect('https://app.paytosocial.test/dashboard/accounts?connected=twitter');

    expect(SocialConnection::query()->where('provider', 'x')->sole()->id)->toBe($login->id)
        ->and(Channel::query()->where('platform', 'twitter')->sole()->id)->toBe($channel->id)
        ->and(Channel::withTrashed()->where('platform', 'twitter')->count())->toBe(1);
});

it('adds or restores nothing through a login removed after it was loaded', function () {
    $loadedBeforeRemoval = SocialConnection::query()->findOrFail($this->login->id);
    removeLogin($this->member, $this->login)->assertOk();
    $page = fn (string $id): Destination => new Destination($id, SocialPlatform::Facebook, ChannelKind::Page, 'Page', null, null, accessToken: "{$id}-fresh-token");

    expect(fn () => app(AddChannels::class)->save($loadedBeforeRemoval, [$page('page-new')], refreshExisting: false))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(AddChannels::class)->save($loadedBeforeRemoval, [$page('page-1')], refreshExisting: true))->toThrow(ModelNotFoundException::class);

    expect(ChannelOfficial::query()->where('external_id', 'page-new')->exists())->toBeFalse()
        ->and($this->pageOne->fresh()->trashed())->toBeTrue()
        ->and(DB::table('channel_official')->where('connection_id', $this->login->id)->whereNotNull('access_token')->count())->toBe(0);
});

it('saves no re-derived Page token when the channel or its login goes away during the listing', function (Closure $removeDuringListing, ?string $tokenLeft) {
    $workspace = $this->member->workspace;
    $provider = new class(fn () => $removeDuringListing($this)) implements ListsDestinations
    {
        public function __construct(private Closure $duringListing) {}

        public function destinations(ConnectionCredentials $credentials): array
        {
            ($this->duringListing)();

            return [new Destination('page-2', SocialPlatform::Facebook, ChannelKind::Page, 'Page Two', null, null, accessToken: 'rederived-page-token')];
        }
    };
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(destinationProviders: ['facebook' => $provider]));

    expect(fn () => app(RederiveChannelToken::class)->execute($workspace, $this->pageTwo->id))->toThrow(AuthenticationExpired::class);

    expect(ChannelOfficial::query()->findOrFail($this->pageTwo->id)->access_token)->toBe($tokenLeft);
})->with([
    'login removed' => [fn ($test) => app(RemoveConnection::class)->execute($test->member->workspace, $test->login->id), null],
    'channel removed' => [fn ($test) => app(RemoveChannel::class)->execute($test->member->workspace, $test->pageTwo->id), null],
    'channel moved to another login' => [function ($test) {
        $other = SocialConnection::factory()->create(['workspace_id' => $test->member->workspace_id, 'provider' => 'facebook_login']);
        ChannelOfficial::query()->whereKey($test->pageTwo->id)->update(['connection_id' => $other->id]);
    }, 'page-2-secret'],
]);

it('saves a re-derived Page token when the channel and its login are still there', function () {
    $provider = new class implements ListsDestinations
    {
        public function destinations(ConnectionCredentials $credentials): array
        {
            return [new Destination('page-2', SocialPlatform::Facebook, ChannelKind::Page, 'Page Two', null, null, accessToken: 'rederived-page-token')];
        }
    };
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(destinationProviders: ['facebook' => $provider]));

    $channel = app(RederiveChannelToken::class)->execute($this->member->workspace, $this->pageTwo->id);

    expect($channel->accessToken())->toBe('rederived-page-token')
        ->and(ChannelOfficial::query()->findOrFail($this->pageTwo->id)->access_token)->toBe('rederived-page-token');
});
