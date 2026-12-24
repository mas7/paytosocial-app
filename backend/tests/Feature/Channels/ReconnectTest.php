<?php

use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\Support\FakeOAuthProvider;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

const RECONNECT_FRONTEND = 'https://app.paytosocial.test';

beforeEach(function () {
    OAuthBrowser::use($this);
    config(['paytosocial.frontend_url' => RECONNECT_FRONTEND]);
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
    }
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
});

/** Graph for a Facebook user who reaches Page One (with its Instagram account) and nothing else. */
function facebookUserFakes(string $userId = 'fb-user-1'): array
{
    return [
        'graph.facebook.com/v21.0/oauth/access_token*' => ['access_token' => 'new-user-token', 'expires_in' => 5184000],
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Page One', 'access_token' => 'fresh-page-token', 'tasks' => ['CREATE_CONTENT'], 'instagram_business_account' => ['id' => 'ig-1', 'username' => 'pageone']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
        'graph.facebook.com/v21.0/me*' => ['id' => $userId, 'name' => 'Dana Rivera', 'picture' => ['data' => ['url' => 'https://cdn.test/dana.jpg']]],
        'graph.facebook.com/v21.0/debug_token*' => ['data' => ['scopes' => ['pages_show_list', 'pages_manage_posts']]],
    ];
}

/** Starts OAuth (optionally as a reconnect of a login) and follows the provider back to the callback. */
function reconnectThroughBrowser(WorkspaceMember $member, string $platform, ?array $fakes, array $input = [], bool $json = false): TestResponse
{
    if ($fakes !== null) {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($fakes);
    }

    $state = test()->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/{$platform}", $input)
        ->assertOk()
        ->json('data.state');
    $url = "/api/v1/social-accounts/oauth/{$platform}/callback?state={$state}&code=authorization-code";

    return $json ? test()->getJson($url) : test()->get($url);
}

function graphCalls(string $path): int
{
    return count(Http::recorded(fn (Request $request): bool => str_contains($request->url(), $path)));
}

it('re-syncs every platform of a returning Facebook login, listing each once', function () {
    $login = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login', 'remote_user_id' => 'fb-user-1']);
    $page = Channel::factory()->viaConnection($login, ['external_id' => 'page-1'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'name' => 'Old name']);
    $gonePage = Channel::factory()->viaConnection($login, ['external_id' => 'page-gone'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);
    $instagram = Channel::factory()->viaConnection($login, ['external_id' => 'ig-1'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram', 'status' => 'lost_access']);
    $goneInstagram = Channel::factory()->viaConnection($login, ['external_id' => 'ig-gone'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram']);

    reconnectThroughBrowser($this->member, 'facebook', facebookUserFakes());

    expect(graphCalls('/me/accounts'))->toBe(2)
        ->and($page->fresh()->name)->toBe('Page One')
        ->and($gonePage->fresh()->status)->toBe(ChannelStatus::LostAccess)
        ->and($instagram->fresh()->status)->toBe(ChannelStatus::Active)
        ->and($goneInstagram->fresh()->status)->toBe(ChannelStatus::LostAccess);
});

it('lists an X login\'s destinations once when it comes back with an existing channel', function () {
    $fake = FakeOAuthProvider::forTwitter();
    reconnectThroughBrowser($this->member, 'twitter', null);
    $channel = Channel::query()->sole();
    $channel->update(['status' => 'lost_access']);
    $fake->destinationCalls = 0;

    reconnectThroughBrowser($this->member, 'twitter', null)->assertRedirect(RECONNECT_FRONTEND.'/dashboard/accounts?connected=twitter');

    expect($fake->destinationCalls)->toBe(1)
        ->and($channel->fresh()->status)->toBe(ChannelStatus::Active);
});

it('does not sync a login connected for the first time', function () {
    reconnectThroughBrowser($this->member, 'facebook', facebookUserFakes());

    expect(graphCalls('/me/accounts'))->toBe(0);
});

it('updates the same login and goes back without the pick screen, also for Facebook', function () {
    $login = SocialConnection::factory()->create([
        'workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login', 'remote_user_id' => 'fb-user-1',
        'access_token' => 'old-token', 'status' => 'needs_reconnect',
    ]);
    Channel::factory()->viaConnection($login, ['external_id' => 'page-1'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);

    reconnectThroughBrowser($this->member, 'facebook', facebookUserFakes(), ['connection' => $login->id])
        ->assertRedirect(RECONNECT_FRONTEND.'/dashboard/accounts?connected=facebook');

    $login->refresh();
    expect($login->access_token)->toBe('new-user-token')
        ->and($login->status)->toBe(ConnectionStatus::Active)
        ->and(SocialConnection::query()->count())->toBe(1);
});

it('tells API callers a reconnect found the same account', function () {
    $fake = FakeOAuthProvider::forTwitter();
    $login = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'x', 'remote_user_id' => 'remote-id', 'status' => 'needs_reconnect']);

    reconnectThroughBrowser($this->member, 'twitter', null, ['connection' => $login->id], json: true)
        ->assertOk()
        ->assertJsonPath('data.reconnect', 'same_account')
        ->assertJsonPath('data.connection.id', $login->id);

    expect($login->fresh()->status)->toBe(ConnectionStatus::Active)
        ->and($login->fresh()->access_token)->toBe('access-secret')
        ->and($fake->exchangeCalls)->toBe(1);
});

it('keeps the login being reconnected as it was when a different person signs in', function () {
    $fake = FakeOAuthProvider::forTwitter();
    $original = SocialConnection::factory()->create([
        'workspace_id' => $this->member->workspace_id, 'provider' => 'x', 'remote_user_id' => 'original-user',
        'name' => 'Original', 'access_token' => 'original-token', 'refresh_token' => 'original-refresh', 'status' => 'needs_reconnect',
    ]);
    $channel = Channel::factory()->viaConnection($original, ['external_id' => 'original-user'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter', 'name' => 'Original channel']);
    $fake->remoteUserId = 'someone-else';

    reconnectThroughBrowser($this->member, 'twitter', null, ['connection' => $original->id])
        ->assertRedirect(RECONNECT_FRONTEND."/dashboard/accounts?reconnect=different_account&login={$original->id}&connected=twitter");

    $original->refresh();
    $other = SocialConnection::query()->where('remote_user_id', 'someone-else')->sole();
    expect($original->access_token)->toBe('original-token')
        ->and($original->refresh_token)->toBe('original-refresh')
        ->and($original->status)->toBe(ConnectionStatus::NeedsReconnect)
        ->and($original->name)->toBe('Original')
        ->and($channel->fresh()->name)->toBe('Original channel')
        ->and(ChannelOfficial::query()->findOrFail($channel->id)->connection_id)->toBe($original->id)
        ->and($other->id)->not->toBe($original->id)
        ->and(Channel::query()->count())->toBe(2);
});

it('never opens the pick screen when a different Facebook user signs in to reconnect', function () {
    $original = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login', 'remote_user_id' => 'fb-user-1', 'status' => 'needs_reconnect']);

    reconnectThroughBrowser($this->member, 'facebook', facebookUserFakes('fb-user-2'), ['connection' => $original->id])
        ->assertRedirect(RECONNECT_FRONTEND."/dashboard/accounts?reconnect=different_account&login={$original->id}");

    expect($original->fresh()->status)->toBe(ConnectionStatus::NeedsReconnect)
        ->and(SocialConnection::query()->where('remote_user_id', 'fb-user-2')->exists())->toBeTrue();
});

it('tells API callers whether the callback was a reconnect', function () {
    $fake = FakeOAuthProvider::forTwitter();
    $original = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'x', 'remote_user_id' => 'original-user']);

    reconnectThroughBrowser($this->member, 'twitter', null, ['connection' => $original->id], json: true)
        ->assertOk()
        ->assertJsonPath('data.reconnect', 'different_account');
    reconnectThroughBrowser($this->member, 'twitter', null, json: true)
        ->assertOk()
        ->assertJsonPath('data.reconnect', null);

    expect($fake->exchangeCalls)->toBe(2);
});
