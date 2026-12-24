<?php

use App\Modules\SocialAccounts\Actions\BeginSocialOAuth;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeOAuthProvider;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    OAuthBrowser::use($this);
    config(['paytosocial.frontend_url' => 'https://app.paytosocial.test/']);
    FakeOAuthProvider::forTwitter();
});

function beginBrowserOAuth(WorkspaceMember $member, string $returnUrl = '/dashboard/accounts'): string
{
    return app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, $returnUrl)['state'];
}

it('sends the browser back to the frontend return path after connecting', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $state = beginBrowserOAuth($member);

    $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&code=authorization-code')
        ->assertRedirect('https://app.paytosocial.test/dashboard/accounts?connected=twitter');

    expect(Channel::query()->where('workspace_id', $member->workspace_id)->count())->toBe(1)
        ->and(SocialConnection::query()->where('workspace_id', $member->workspace_id)->count())->toBe(1);
});

it('keeps the query string of the return path', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $state = beginBrowserOAuth($member, '/dashboard/posts/new?draft=abc');

    $this->get('/api/v1/workspaces/'.$member->workspace_id.'/social-accounts/oauth/twitter/callback?state='.$state.'&code=authorization-code')
        ->assertRedirect('https://app.paytosocial.test/dashboard/posts/new?draft=abc&connected=twitter');
});

it('returns a declined authorization to the frontend with its error code', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $state = beginBrowserOAuth($member);

    $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&error=access_denied')
        ->assertRedirect('https://app.paytosocial.test/dashboard/accounts?error=OAUTH_PROVIDER_DENIED');

    expect(SocialOAuthAttempt::query()->firstOrFail()->consumed_at)->not->toBeNull();
});

it('sends a replayed or unknown state to the accounts page', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $state = beginBrowserOAuth($member, '/dashboard/posts/new');
    $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&code=authorization-code');

    $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&code=authorization-code')
        ->assertRedirect('https://app.paytosocial.test/dashboard/posts/new?error=OAUTH_STATE_INVALID');
    $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.str_repeat('a', 64).'&code=authorization-code')
        ->assertRedirect('https://app.paytosocial.test/dashboard/accounts?error=OAUTH_STATE_INVALID');
});

it('reports an unexpected provider failure and still returns the browser', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    FakeOAuthProvider::forTwitter(new RuntimeException('provider exploded'));
    $state = beginBrowserOAuth($member);

    $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&code=authorization-code')
        ->assertRedirect('https://app.paytosocial.test/dashboard/accounts?error=OAUTH_FAILED');
});

it('keeps answering API callers with JSON', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $state = beginBrowserOAuth($member);

    $this->getJson('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&code=authorization-code')
        ->assertOk()
        ->assertJsonPath('data.connection.provider', 'x')
        ->assertJsonPath('data.channels.0.platform', 'twitter')
        ->assertJsonPath('data.next', 'done');
});

it('logs why a browser connection failed', function () {
    Log::spy();
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $state = beginBrowserOAuth($member);

    $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&error=access_denied')->assertRedirect();

    Log::shouldHaveReceived('warning')->once()->with('Social account connection failed.', [
        'platform' => 'twitter',
        'error_code' => 'OAUTH_PROVIDER_DENIED',
    ]);
});
