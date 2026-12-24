<?php

use App\Modules\SocialAccounts\Actions\BeginSocialOAuth;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeOAuthProvider;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

it('creates a short-lived hashed state bound to the actor and workspace', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $provider = new class implements SocialOAuthProvider
    {
        public function authorizationUrl(SocialOAuthAttempt $attempt): string
        {
            return 'https://provider.test/authorize?state='.$attempt->rawState().'&code_challenge='.$attempt->pkceChallenge().'&code_challenge_method=S256';
        }

        public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
        {
            return new ConnectedLogin(ConnectionProvider::X, 'remote-id', 'Account', null, [], new TokenSet('access', null, null, null));
        }
    };

    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        oauthProviders: ['twitter' => $provider],
    ));

    $result = app(BeginSocialOAuth::class)->execute(
        $member->user,
        $member->workspace,
        SocialPlatform::Twitter,
        OAuthBrowser::TOKEN,
        '/dashboard/accounts',
    );

    expect($result['state'])->toHaveLength(64)
        ->and($result['expires_in'])->toBe(600)
        ->and($result['authorization_url'])->toContain('state='.$result['state'])
        ->and($result['authorization_url'])->toContain('code_challenge_method=S256');

    $attempt = SocialOAuthAttempt::query()->firstOrFail();
    $stored = DB::table('social_oauth_attempts')->where('id', $attempt->id)->first();

    expect($stored->state_hash)->toBe(hash('sha256', $result['state']))
        ->and($attempt->workspace_id)->toBe($member->workspace_id)
        ->and($attempt->user_id)->toBe($member->user_id)
        ->and($attempt->platform)->toBe(SocialPlatform::Twitter)
        ->and($attempt->return_url)->toBe('/dashboard/accounts')
        ->and($attempt->pkce_verifier)->not->toBeNull()
        ->and($attempt->expires_at)->toBeGreaterThan(CarbonImmutable::now()->addMinutes(9));
});

it('rejects an unsafe oauth return url before creating an attempt', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);

    expect(fn () => app(BeginSocialOAuth::class)->execute(
        $member->user,
        $member->workspace,
        SocialPlatform::Twitter,
        OAuthBrowser::TOKEN,
        'https://evil.test/callback',
    ))->toThrow(ValidationException::class);

    expect(SocialOAuthAttempt::query()->count())->toBe(0);
});

it('starts oauth through the authenticated workspace route', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $provider = new class implements SocialOAuthProvider
    {
        public function authorizationUrl(SocialOAuthAttempt $attempt): string
        {
            return 'https://provider.test/authorize';
        }

        public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
        {
            return new ConnectedLogin(ConnectionProvider::X, 'remote-id', 'Account', null, [], new TokenSet('access', null, null, null));
        }
    };
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        oauthProviders: ['twitter' => $provider],
    ));

    $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth", [
            'platform' => 'twitter',
        ])
        ->assertOk()
        ->assertJsonPath('data.platform', 'twitter')
        ->assertJsonPath('data.expires_in', 600);
});

it('records which Instagram route an attempt goes through', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    config([
        'services.social.instagram' => ['app_id' => 'facebook-app', 'redirect_uri' => 'https://app.test/instagram/callback'],
        'services.social.instagram_login' => ['app_id' => 'ig-login-app', 'redirect_uri' => 'https://app.test/instagram/callback'],
    ]);

    $instagramLogin = $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/instagram", ['route' => 'instagram_login'])
        ->assertOk()
        ->json('data');
    $facebookLogin = $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth", ['platform' => 'instagram', 'route' => 'facebook_login'])
        ->assertOk()
        ->json('data');

    $attempts = SocialOAuthAttempt::query()->get()->keyBy(fn (SocialOAuthAttempt $attempt): string => $attempt->getAttribute('state_hash'));
    expect($attempts[hash('sha256', $instagramLogin['state'])]->provider)->toBe(ConnectionProvider::InstagramLogin)
        ->and($instagramLogin['authorization_url'])->toContain('www.instagram.com/oauth/authorize')
        ->and($instagramLogin['authorization_url'])->toContain('client_id=ig-login-app')
        ->and($attempts[hash('sha256', $facebookLogin['state'])]->provider)->toBe(ConnectionProvider::FacebookLogin)
        ->and($facebookLogin['authorization_url'])->toContain('www.facebook.com/v21.0/dialog/oauth');
});

it('refuses a login route for any platform but Instagram', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);

    $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth", ['platform' => 'facebook', 'route' => 'instagram_login'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['route'], 'error.details.errors');

    expect(SocialOAuthAttempt::query()->count())->toBe(0);
});

it('records which login a reconnect is for', function () {
    FakeOAuthProvider::forTwitter();
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $login = SocialConnection::factory()->create(['workspace_id' => $member->workspace_id, 'provider' => 'x']);

    $state = $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/twitter", ['connection' => $login->id])
        ->assertOk()
        ->json('data.state');
    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/twitter")->assertOk();

    $attempts = SocialOAuthAttempt::query()->get();
    expect($attempts->first(fn (SocialOAuthAttempt $attempt): bool => $attempt->getAttribute('state_hash') === hash('sha256', $state))->reconnect_connection_id)->toBe($login->id)
        ->and($attempts->whereNull('reconnect_connection_id'))->toHaveCount(1);
});

it('refuses to reconnect a login that is not this workspace\'s login for that platform and route', function (Closure $login, string $platform, array $input) {
    config(['services.social.instagram_login' => ['app_id' => 'ig-login-app', 'redirect_uri' => 'https://app.test/instagram/callback']]);
    FakeOAuthProvider::forTwitter();
    $member = WorkspaceMember::factory()->create(['role' => 'member']);

    $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/{$platform}", [...$input, 'connection' => $login($member)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['connection'], 'error.details.errors');

    expect(SocialOAuthAttempt::query()->count())->toBe(0);
})->with([
    'another workspace' => [fn (WorkspaceMember $member) => SocialConnection::factory()->create(['provider' => 'x'])->id, 'twitter', []],
    'unknown' => [fn () => '01a13c5e-c4c3-72c2-ba16-f54506d83f18', 'twitter', []],
    'not a uuid' => [fn () => 'not-a-login', 'twitter', []],
    'Facebook login for X' => [fn (WorkspaceMember $member) => SocialConnection::factory()->create(['workspace_id' => $member->workspace_id, 'provider' => 'facebook_login'])->id, 'twitter', []],
    'Instagram Login without its route' => [fn (WorkspaceMember $member) => SocialConnection::factory()->create(['workspace_id' => $member->workspace_id, 'provider' => 'instagram_login'])->id, 'instagram', []],
    'removed' => [fn (WorkspaceMember $member) => tap(SocialConnection::factory()->create(['workspace_id' => $member->workspace_id, 'provider' => 'x']))->delete()->id, 'twitter', []],
]);

it('accepts an Instagram Login reconnect through its route', function () {
    config(['services.social.instagram_login' => ['app_id' => 'ig-login-app', 'redirect_uri' => 'https://app.test/instagram/callback']]);
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $login = SocialConnection::factory()->create(['workspace_id' => $member->workspace_id, 'provider' => 'instagram_login']);

    $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/instagram", ['route' => 'instagram_login', 'connection' => $login->id])
        ->assertOk();

    expect(SocialOAuthAttempt::query()->sole()->reconnect_connection_id)->toBe($login->id);
});
