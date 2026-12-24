<?php

use App\Modules\Publishing\Actions\PublishTarget;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

const IG_FRONTEND = 'https://app.paytosocial.test';

beforeEach(function () {
    OAuthBrowser::use($this);
    config([
        'paytosocial.frontend_url' => IG_FRONTEND,
        'services.social.instagram' => ProviderDataset::all()['instagram']['config'],
        'services.social.instagram_login' => ProviderDataset::instagramLogin()['config'],
    ]);
    Http::preventStrayRequests();
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
});

/** Instagram Login's code exchange, long-lived token and /me, for an account of the given type. */
function instagramLoginFakes(string $accountType = 'BUSINESS'): array
{
    $case = ProviderDataset::instagramLogin();

    return [
        'api.instagram.com/oauth/access_token' => $case['token_shapes']['flat'],
        'graph.instagram.com/access_token*' => $case['oauth_fakes']['graph.instagram.com/access_token*'],
        'graph.instagram.com/v21.0/me*' => [...$case['me'], 'account_type' => $accountType],
    ];
}

function beginInstagram(WorkspaceMember $member, array $body = []): TestResponse
{
    return test()->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/instagram", $body);
}

function instagramLoginCallback(WorkspaceMember $member): TestResponse
{
    $state = beginInstagram($member, ['route' => 'instagram_login'])->assertOk()->json('data.state');

    return test()->get("/api/v1/social-accounts/oauth/instagram/callback?state={$state}&code=authorization-code");
}

it('starts Instagram Login on instagram.com with its own app and scopes', function () {
    $url = beginInstagram($this->member, ['route' => 'instagram_login'])->assertOk()->json('data.authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://www.instagram.com/oauth/authorize?')
        ->and($query['client_id'])->toBe('ig-login-app')
        ->and($query['scope'])->toBe('instagram_business_basic,instagram_business_content_publish')
        ->and($query['redirect_uri'])->toBe('https://app.test/oauth/instagram/callback')
        ->and(SocialOAuthAttempt::query()->sole()->provider)->toBe(ConnectionProvider::InstagramLogin);
});

it('still connects Instagram through Facebook Login when no route is given', function () {
    $url = beginInstagram($this->member)->assertOk()->json('data.authorization_url');

    expect($url)->toStartWith('https://www.facebook.com/v21.0/dialog/oauth?')
        ->and(SocialOAuthAttempt::query()->sole()->provider)->toBeNull();
});

it('only takes a route for Instagram', function () {
    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/social-accounts/oauth/facebook", ['route' => 'instagram_login'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['route'], 'error.details.errors');
    beginInstagram($this->member, ['route' => 'tiktok'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['route'], 'error.details.errors');

    expect(SocialOAuthAttempt::query()->count())->toBe(0);
});

it('connects one professional account through Instagram Login and adds it as a channel', function () {
    $this->freezeTime();
    Http::fake(instagramLoginFakes());

    instagramLoginCallback($this->member)->assertRedirect(IG_FRONTEND.'/dashboard/accounts?connected=instagram');

    $connection = SocialConnection::query()->sole();
    $channel = Channel::query()->sole();
    $official = ChannelOfficial::query()->sole();
    expect($connection->provider)->toBe(ConnectionProvider::InstagramLogin)
        ->and($connection->remote_user_id)->toBe('17841400000000001')
        ->and($connection->access_token)->toBe('ig-long')
        ->and(DB::table('social_connections')->value('access_token'))->not->toContain('ig-long')
        ->and($connection->refresh_token)->toBeNull()
        ->and($connection->access_token_expires_at->toDateTimeString())->toBe(now()->addSeconds(5183944)->toDateTimeString())
        ->and($channel->platform->value)->toBe('instagram')
        ->and($channel->kind)->toBe(ChannelKind::BusinessAccount)
        ->and($channel->status)->toBe(ChannelStatus::Active)
        ->and($channel->handle)->toBe('studio')
        ->and($official->external_id)->toBe('17841400000000001')
        ->and($official->connection_id)->toBe($connection->id)
        ->and($official->access_token)->toBeNull();
    Http::assertSentInOrder([
        fn (Request $request): bool => str_starts_with($request->url(), 'https://api.instagram.com/oauth/access_token'),
        fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.instagram.com/access_token?'),
        fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.instagram.com/v21.0/me?'),
        fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.instagram.com/v21.0/me?'),
    ]);

    Http::fake(instagramLoginFakes());
    instagramLoginCallback($this->member)->assertRedirect(IG_FRONTEND.'/dashboard/accounts?connected=instagram');
    expect(SocialConnection::query()->count())->toBe(1)
        ->and(Channel::query()->count())->toBe(1);

    $this->actingAs($this->member->user)->getJson("/api/v1/workspaces/{$this->member->workspace_id}/channels")
        ->assertOk()
        ->assertJsonPath('data.channels.0.connection.provider', 'instagram_login')
        ->assertJsonPath('data.channels.0.connection.id', $connection->id);
});

it('adds no channel for a personal account and shows why on the pick screen', function () {
    Http::fake(instagramLoginFakes('PERSONAL'));

    $response = instagramLoginCallback($this->member);

    $connection = SocialConnection::query()->sole();
    $response->assertRedirect(IG_FRONTEND."/dashboard/accounts/add?connection={$connection->id}&platform=instagram");
    expect(Channel::query()->count())->toBe(0);

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$connection->id}/destinations?platform=instagram")
        ->assertOk()
        ->assertJsonPath('data.destinations.0.external_id', '17841400000000001')
        ->assertJsonPath('data.destinations.0.can_publish', false)
        ->assertJsonPath('data.destinations.0.reason', 'Switch this Instagram account to a professional (Business or Creator) account');
});

it('moves an account already added through Facebook onto its Instagram Login', function () {
    $facebookLogin = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login']);
    $channel = Channel::factory()
        ->viaConnection($facebookLogin, ['external_id' => '17841400000000001', 'access_token' => 'page-token'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram']);
    Http::fake(instagramLoginFakes());

    instagramLoginCallback($this->member)->assertRedirect(IG_FRONTEND.'/dashboard/accounts?connected=instagram');

    $instagramLogin = SocialConnection::query()->where('provider', 'instagram_login')->sole();
    $official = ChannelOfficial::query()->sole();
    expect(Channel::query()->sole()->id)->toBe($channel->id)
        ->and($official->connection_id)->toBe($instagramLogin->id)
        ->and($official->access_token)->toBeNull();
});

it('leaves an Instagram Login channel where it is when the Facebook pick screen adds the same account', function () {
    $instagramLogin = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'instagram_login']);
    $channel = Channel::factory()
        ->viaConnection($instagramLogin, ['external_id' => 'ig-1'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram']);
    $facebookLogin = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login']);
    Http::fake([
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Page One', 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT'], 'instagram_business_account' => ['id' => 'ig-1', 'username' => 'studio']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
    ]);

    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$facebookLogin->id}/channels", ['platform' => 'instagram', 'external_ids' => ['ig-1']])
        ->assertCreated()
        ->assertJsonPath('data.channels.0.id', $channel->id);

    expect(ChannelOfficial::query()->sole()->connection_id)->toBe($instagramLogin->id);
});

it('publishes to an Instagram Login channel on graph.instagram.com with the login token', function () {
    Sleep::fake();
    $login = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'instagram_login', 'access_token' => 'ig-login-token']);
    $channel = Channel::factory()->viaConnection($login, ['external_id' => 'ig-1'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram']);
    $image = Storage::disk(config('paytosocial.media_disk'))->url("media/{$this->member->workspace_id}/photo.jpg");
    $post = Post::factory()->forChannel($channel, ['platform_settings' => ['post_type' => 'story']])->create(['workspace_id' => $this->member->workspace_id, 'media_urls' => [$image]]);
    Http::fake([
        'graph.instagram.com/v21.0/ig-1/media_publish' => ['id' => 'ig-post'],
        'graph.instagram.com/v21.0/ig-1/media' => ['id' => 'ig-container'],
        'graph.instagram.com/v21.0/ig-container?fields=status_code' => ['status_code' => 'FINISHED'],
        'graph.instagram.com/v21.0/ig-post*' => ['permalink' => 'https://instagram.com/stories/studio/1'],
    ]);

    app(PublishTarget::class)->execute($post->targets()->sole()->id);

    expect($post->targets()->sole()->status)->toBe(PublishingTargetStatus::Published);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.instagram.com/v21.0/ig-1/media'
        && $request->hasHeader('Authorization', 'Bearer ig-login-token')
        && $request->data()['media_type'] === 'STORIES');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.instagram.com/v21.0/ig-1/media_publish'
        && $request->hasHeader('Authorization', 'Bearer ig-login-token'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com'));
});
