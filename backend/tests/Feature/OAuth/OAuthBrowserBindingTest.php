<?php

use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\FakeOAuthProvider;

uses(LazilyRefreshDatabase::class);

const OAUTH_COOKIE = 'paytosocial_oauth_browser';

beforeEach(function () {
    config(['paytosocial.frontend_url' => 'https://app.paytosocial.test']);
    $this->provider = FakeOAuthProvider::forTwitter();
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
});

/** Starts connecting X the way the dashboard does: a signed-in request from the frontend's origin. */
function startFromDashboard(WorkspaceMember $member): TestResponse
{
    return test()->actingAs($member->user)
        ->withHeader('Origin', 'http://localhost:3000')
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/twitter")
        ->assertOk();
}

function browserCookie(TestResponse $response): Cookie
{
    return $response->getCookie(OAUTH_COOKIE, decrypt: false) ?? throw new RuntimeException('No OAuth browser cookie was set.');
}

/** The provider sends the browser back: no frontend origin, only the cookies the browser holds. */
function returnFromProvider(string $state, ?string $cookie, string $query = '&code=authorization-code'): TestResponse
{
    test()->flushHeaders();
    $server = [];
    $cookies = $cookie === null ? [] : [OAUTH_COOKIE => $cookie];

    return test()->call('GET', '/api/v1/social-accounts/oauth/twitter/callback?state='.$state.$query, [], $cookies, [], $server);
}

it('connects the account when the browser that started comes back', function () {
    $started = startFromDashboard($this->member);

    returnFromProvider($started->json('data.state'), browserCookie($started)->getValue())
        ->assertRedirect('https://app.paytosocial.test/dashboard/accounts?connected=twitter');

    expect(SocialConnection::query()->where('workspace_id', $this->member->workspace_id)->count())->toBe(1);
});

it('refuses someone else\'s browser, so an approval link cannot take over their account', function (?string $cookie) {
    $started = startFromDashboard($this->member);

    returnFromProvider($started->json('data.state'), $cookie)
        ->assertRedirect('https://app.paytosocial.test/dashboard/accounts?error=OAUTH_STATE_INVALID');

    expect(SocialConnection::query()->count())->toBe(0)
        ->and(SocialOAuthAttempt::query()->sole()->consumed_at)->toBeNull();
})->with([
    'no cookie' => [null],
    'another browser\'s cookie' => [str_repeat('b', 64)],
    'a malformed cookie' => ['nonsense'],
]);

it('refuses someone else\'s browser on the JSON and workspace callbacks and when the provider declined', function () {
    $state = startFromDashboard($this->member)->json('data.state');
    $this->flushHeaders();

    $this->getJson("/api/v1/social-accounts/oauth/twitter/callback?state={$state}&code=authorization-code")
        ->assertUnauthorized()->assertJsonPath('error.code', 'OAUTH_STATE_INVALID');
    $this->getJson("/api/v1/workspaces/{$this->member->workspace_id}/social-accounts/oauth/twitter/callback?state={$state}&code=authorization-code")
        ->assertUnauthorized()->assertJsonPath('error.code', 'OAUTH_STATE_INVALID');
    returnFromProvider($state, null, '&error=access_denied')->assertRedirectContains('error=OAUTH_STATE_INVALID');

    expect(SocialConnection::query()->count())->toBe(0);
});

it('refuses an attempt that was never tied to a browser', function () {
    $started = startFromDashboard($this->member);
    DB::table('social_oauth_attempts')->update(['browser_hash' => null]);

    returnFromProvider($started->json('data.state'), browserCookie($started)->getValue())
        ->assertRedirectContains('error=OAUTH_STATE_INVALID');
});

it('keeps two connections started in two tabs working', function () {
    $first = startFromDashboard($this->member);
    $cookie = browserCookie($first)->getValue();
    $second = $this->withCredentials()->withUnencryptedCookie(OAUTH_COOKIE, $cookie)
        ->withHeader('Origin', 'http://localhost:3000')
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/social-accounts/oauth/twitter")->assertOk();

    expect(browserCookie($second)->getValue())->toBe($cookie);
    returnFromProvider($first->json('data.state'), $cookie)->assertRedirectContains('connected=twitter');
    returnFromProvider($second->json('data.state'), $cookie)->assertRedirectContains('connected=twitter');
});

it('sets a short-lived cookie scripts cannot read, and never returns its value', function () {
    config(['session.secure' => true, 'session.domain' => '.paytosocial.test']);
    $started = startFromDashboard($this->member);
    $cookie = browserCookie($started);

    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getDomain())->toBe('.paytosocial.test')
        ->and($cookie->getMaxAge())->toBeGreaterThan(0)->toBeLessThanOrEqual(600)
        ->and($cookie->getValue())->toMatch('/^[a-f0-9]{64}$/')
        ->and($started->getContent())->not->toContain($cookie->getValue())
        ->and(DB::table('social_oauth_attempts')->value('browser_hash'))->toBe(hash('sha256', $cookie->getValue()));
});
