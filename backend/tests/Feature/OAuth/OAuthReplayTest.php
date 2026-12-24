<?php

use App\Exceptions\DomainException;
use App\Modules\Billing\Exceptions\SubscriptionRequired;
use App\Modules\SocialAccounts\Actions\BeginSocialOAuth;
use App\Modules\SocialAccounts\Actions\CompleteSocialOAuth;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeOAuthProvider;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => OAuthBrowser::use($this));

function oauthProvider(): FakeOAuthProvider
{
    return new FakeOAuthProvider;
}

function configureOauthProvider(FakeOAuthProvider $provider): void
{
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        oauthProviders: ['twitter' => $provider],
        destinationProviders: ['twitter' => $provider],
    ));
}

it('consumes oauth state once and upserts the login and its channel in its workspace', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $provider = oauthProvider();
    configureOauthProvider($provider);

    $started = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, '/dashboard/accounts');
    $result = app(CompleteSocialOAuth::class)->execute(SocialPlatform::Twitter, $started['state'], OAuthBrowser::TOKEN, 'authorization-code');
    $connection = $result->connection->fresh();

    expect($connection->workspace_id)->toBe($member->workspace_id)
        ->and($connection->connected_by_user_id)->toBe($member->user_id)
        ->and($connection->remote_user_id)->toBe('remote-id')
        ->and($connection->access_token)->toBe('access-secret')
        ->and($connection->refresh_token)->toBe('refresh-secret')
        ->and($result->next)->toBe('done')
        ->and($result->channels)->toHaveCount(1)
        ->and($result->channels[0]->workspace_id)->toBe($member->workspace_id)
        ->and(SocialOAuthAttempt::query()->firstOrFail()->consumed_at)->not->toBeNull()
        ->and($provider->exchangeCalls)->toBe(1);
});

it('rejects replay and cross-workspace oauth callbacks without another provider exchange', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $foreign = WorkspaceMember::factory()->create(['role' => 'member']);
    $provider = oauthProvider();
    configureOauthProvider($provider);

    $started = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, '/dashboard/accounts');
    app(CompleteSocialOAuth::class)->execute(SocialPlatform::Twitter, $started['state'], OAuthBrowser::TOKEN, 'authorization-code', $member->workspace_id);

    expect(fn () => app(CompleteSocialOAuth::class)->execute(SocialPlatform::Twitter, $started['state'], OAuthBrowser::TOKEN, 'authorization-code'))
        ->toThrow(DomainException::class);

    $second = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, '/dashboard/accounts');
    expect(fn () => app(CompleteSocialOAuth::class)->execute(SocialPlatform::Twitter, $second['state'], OAuthBrowser::TOKEN, 'authorization-code', $foreign->workspace_id))
        ->toThrow(DomainException::class);

    expect($provider->exchangeCalls)->toBe(1);
});

it('rejects expired oauth state', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $provider = oauthProvider();
    configureOauthProvider($provider);
    $started = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, '/dashboard/accounts');
    SocialOAuthAttempt::query()->update(['expires_at' => now()->subSecond()]);

    expect(fn () => app(CompleteSocialOAuth::class)->execute(SocialPlatform::Twitter, $started['state'], OAuthBrowser::TOKEN, 'authorization-code'))
        ->toThrow(DomainException::class);

    expect($provider->exchangeCalls)->toBe(0);
});

it('consumes the state when the provider declines authorization', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $provider = oauthProvider();
    configureOauthProvider($provider);
    $started = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, '/dashboard/accounts');

    $this->getJson('/api/v1/social-accounts/oauth/twitter/callback?state='.$started['state'].'&error=access_denied')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'OAUTH_PROVIDER_DENIED');

    expect(DB::table('social_oauth_attempts')->whereNotNull('consumed_at')->count())->toBe(1)
        ->and($provider->exchangeCalls)->toBe(0);
});

it('does not exchange the code when the owner lost access before the callback', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $provider = oauthProvider();
    configureOauthProvider($provider);

    $started = app(BeginSocialOAuth::class)->execute($owner->user, $owner->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, '/dashboard/accounts');
    $owner->user->forceFill(['trial_ends_at' => now()->subMinute()])->save();

    expect(fn () => app(CompleteSocialOAuth::class)->execute(SocialPlatform::Twitter, $started['state'], OAuthBrowser::TOKEN, 'authorization-code'))
        ->toThrow(SubscriptionRequired::class)
        ->and($provider->exchangeCalls)->toBe(0);
});
