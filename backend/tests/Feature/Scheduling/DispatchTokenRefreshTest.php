<?php

use App\Modules\SocialAccounts\Actions\RefreshConnectionToken;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Jobs\RefreshConnectionTokenJob;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
});

/** @param array<string, mixed> $attributes */
function connectedLogin(string $workspaceId, array $attributes = []): SocialConnection
{
    return SocialConnection::factory()->create([
        'workspace_id' => $workspaceId,
        'provider' => 'x',
        'refresh_token' => 'refresh-1',
        'access_token_expires_at' => now()->addMinutes(10),
        ...$attributes,
    ]);
}

function refresher(TokenSet|Throwable $outcome): object
{
    $refresher = new class($outcome) implements RefreshesSocialTokens
    {
        public int $calls = 0;

        public function __construct(private TokenSet|Throwable $outcome) {}

        public function refresh(TokenSet $tokens): TokenSet
        {
            $this->calls++;

            return $this->outcome instanceof Throwable ? throw $this->outcome : $this->outcome;
        }
    };
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(refreshProviders: ['twitter' => $refresher]));

    return $refresher;
}

it('queues one refresh per active login whose token expires soon', function () {
    Queue::fake();
    $expiring = connectedLogin($this->owner->workspace_id);
    Channel::factory()->count(2)->viaConnection($expiring)->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    connectedLogin($this->owner->workspace_id, ['access_token_expires_at' => now()->addDays(2)]);
    connectedLogin($this->owner->workspace_id, ['provider' => 'facebook_login']);
    connectedLogin($this->owner->workspace_id, ['status' => 'needs_reconnect']);
    connectedLogin($this->owner->workspace_id, ['refresh_token' => null]);
    connectedLogin($this->owner->workspace_id, ['refresh_token_expires_at' => now()->subDay()]);

    $this->artisan('social-accounts:dispatch-token-refreshes')->assertSuccessful();

    Queue::assertPushedTimes(RefreshConnectionTokenJob::class, 1);
    Queue::assertPushed(RefreshConnectionTokenJob::class, fn (RefreshConnectionTokenJob $job): bool => $job->connectionId === $expiring->id
        && $job->queue === 'tokens'
        && ! str_contains(serialize($job), $expiring->access_token)
        && ! str_contains(serialize($job), 'refresh-1'));
});

it('stores the refreshed token', function () {
    refresher(new TokenSet('fresh-token', 'refresh-2', now()->addHours(2)->toImmutable(), null));
    $connection = connectedLogin($this->owner->workspace_id);

    RefreshConnectionTokenJob::dispatchSync($connection->id);

    expect($connection->fresh()->access_token)->toBe('fresh-token')
        ->and($connection->fresh()->refresh_token)->toBe('refresh-2');
});

it('refreshes a login on request and keeps the tokens out of the response', function () {
    refresher(new TokenSet('rotated-access', 'rotated-refresh', now()->addHours(2)->toImmutable(), null));
    $member = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'member']);
    $connection = connectedLogin($this->owner->workspace_id, ['access_token_expires_at' => now()->subMinute()]);

    $response = $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/connections/{$connection->id}/refresh")
        ->assertOk()
        ->assertJsonPath('data.connection.id', $connection->id)
        ->assertJsonPath('data.connection.status', 'active');

    expect($connection->fresh()->access_token)->toBe('rotated-access')
        ->and($response->getContent())->not->toContain('rotated-access', 'rotated-refresh');
});

it('keeps the login active and retries later after a temporary failure', function () {
    refresher(new TemporaryPlatformFailure);
    $connection = connectedLogin($this->owner->workspace_id);

    expect(fn () => (new RefreshConnectionTokenJob($connection->id))->handle(app(RefreshConnectionToken::class)))
        ->toThrow(TemporaryPlatformFailure::class);

    expect($connection->fresh()->status->value)->toBe('active')
        ->and((new RefreshConnectionTokenJob($connection->id))->tries)->toBeGreaterThan(1);
});

it('asks for a reconnect without retrying when the platform revoked access, leaving the channels as they are', function () {
    Event::fake([ConnectionNeedsReconnect::class]);
    refresher(new AuthenticationExpired);
    $connection = connectedLogin($this->owner->workspace_id);
    $channel = Channel::factory()->viaConnection($connection)->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);

    (new RefreshConnectionTokenJob($connection->id))->handle(app(RefreshConnectionToken::class));

    expect($connection->fresh()->status->value)->toBe('needs_reconnect')
        ->and($channel->fresh()->status->value)->toBe('active');
    Event::assertDispatchedTimes(ConnectionNeedsReconnect::class, 1);
});

it('answers a refresh the platform rejects with expired authentication', function () {
    refresher(new AuthenticationExpired);
    $connection = connectedLogin($this->owner->workspace_id, ['access_token_expires_at' => now()->subMinute()]);

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/connections/{$connection->id}/refresh")
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'PLATFORM_AUTHENTICATION_EXPIRED');

    expect($connection->fresh()->status->value)->toBe('needs_reconnect');
});

it('does not call the platform for a workspace without access', function () {
    $refresher = refresher(new TokenSet('fresh-token', null, now()->addHour()->toImmutable(), null));
    $this->owner->user->forceFill(['trial_ends_at' => now()->subDay()])->save();
    $connection = connectedLogin($this->owner->workspace_id);

    (new RefreshConnectionTokenJob($connection->id))->handle(app(RefreshConnectionToken::class));

    expect($refresher->calls)->toBe(0)
        ->and($connection->fresh()->status->value)->toBe('active');
});

/** An Instagram Login: a 60-day token renewed with itself, no refresh token. */
function instagramLogin(string $workspaceId, array $attributes = []): SocialConnection
{
    return SocialConnection::factory()->create([
        'workspace_id' => $workspaceId,
        'provider' => 'instagram_login',
        'access_token' => 'ig-current',
        'refresh_token' => null,
        'access_token_expires_at' => now()->addDays(10),
        ...$attributes,
    ]);
}

it('queues Instagram Login tokens in their last two weeks, but not expired ones', function () {
    Queue::fake();
    $expiring = instagramLogin($this->owner->workspace_id);
    instagramLogin($this->owner->workspace_id, ['access_token_expires_at' => now()->addDays(20)]);
    instagramLogin($this->owner->workspace_id, ['access_token_expires_at' => now()->subMinute()]);
    instagramLogin($this->owner->workspace_id, ['status' => 'needs_reconnect']);

    $this->artisan('social-accounts:dispatch-token-refreshes')->assertSuccessful();

    Queue::assertPushedTimes(RefreshConnectionTokenJob::class, 1);
    Queue::assertPushed(RefreshConnectionTokenJob::class, fn (RefreshConnectionTokenJob $job): bool => $job->connectionId === $expiring->id);
});

it('renews an Instagram Login token with the token itself and stores the new one', function () {
    config(['services.social.instagram_login' => ['app_id' => 'ig-login-app', 'app_secret' => 'ig-login-secret']]);
    Http::preventStrayRequests();
    Http::fake(['graph.instagram.com/refresh_access_token*' => ['access_token' => 'ig-renewed', 'token_type' => 'bearer', 'expires_in' => 5184000]]);
    $this->freezeTime();
    $connection = instagramLogin($this->owner->workspace_id);

    RefreshConnectionTokenJob::dispatchSync($connection->id);

    expect($connection->fresh()->access_token)->toBe('ig-renewed')
        ->and($connection->fresh()->refresh_token)->toBeNull()
        ->and($connection->fresh()->access_token_expires_at->toDateTimeString())->toBe(now()->addDays(60)->toDateTimeString());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'grant_type=ig_refresh_token') && str_contains($request->url(), 'access_token=ig-current'));
});

it('asks for a reconnect when Instagram rejects the token it would renew', function () {
    Event::fake([ConnectionNeedsReconnect::class]);
    Http::preventStrayRequests();
    Http::fake(['graph.instagram.com/refresh_access_token*' => Http::response(['error' => ['code' => 190, 'message' => 'Error validating access token']], 400)]);
    $connection = instagramLogin($this->owner->workspace_id);

    (new RefreshConnectionTokenJob($connection->id))->handle(app(RefreshConnectionToken::class));

    expect($connection->fresh()->status->value)->toBe('needs_reconnect')
        ->and($connection->fresh()->access_token)->toBe('ig-current');
    Event::assertDispatchedTimes(ConnectionNeedsReconnect::class, 1);
});

it('leaves an Instagram Login token outside its last two weeks alone on a manual refresh', function () {
    Http::preventStrayRequests();
    Http::fake();
    $connection = instagramLogin($this->owner->workspace_id, ['access_token_expires_at' => now()->addDays(40)]);

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/connections/{$connection->id}/refresh")
        ->assertOk();

    Http::assertNothingSent();
});
