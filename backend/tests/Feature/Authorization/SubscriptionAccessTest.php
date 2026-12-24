<?php

use App\Modules\Billing\Exceptions\SubscriptionRequired;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Actions\RefreshConnectionToken;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function ownerOf(Workspace $workspace): User
{
    return $workspace->members()->where('role', 'owner')->firstOrFail()->user;
}

function endTrial(User $user): void
{
    $user->forceFill(['trial_ends_at' => now()->subMinute()])->save();
}

it('lets invited members work on the owner trial even when their own trial has ended', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    endTrial($member->user);

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/posts")->assertOk();
});

it('keeps workspaces readable once the owner has no trial or subscription', function (string $path) {
    $member = WorkspaceMember::factory()->create(['role' => 'admin']);
    endTrial(ownerOf($member->workspace));

    $this->actingAs($member->user)
        ->getJson("/api/v1/workspaces/{$member->workspace_id}{$path}")
        ->assertOk();
})->with([
    'posts' => ['/posts'],
    'calendar' => ['/calendar'],
    'templates' => ['/templates'],
    'team' => ['/team'],
    'api keys' => ['/api-keys'],
    'channels' => ['/channels'],
    'connections' => ['/connections'],
]);

it('returns 402 on workspace changes once the owner has no trial or subscription', function (string $method, string $path, array $body) {
    $member = WorkspaceMember::factory()->create(['role' => 'admin']);
    endTrial(ownerOf($member->workspace));

    $this->actingAs($member->user)
        ->json($method, "/api/v1/workspaces/{$member->workspace_id}{$path}", $body)
        ->assertStatus(402)
        ->assertJsonPath('error.code', 'SUBSCRIPTION_REQUIRED');
})->with([
    'create post' => ['POST', '/posts', ['content' => 'Hello']],
    'create template' => ['POST', '/templates', ['name' => 'Launch', 'content' => 'We are live']],
    'rename workspace' => ['PATCH', '', ['name' => 'Renamed']],
    'invite' => ['POST', '/invitations', ['email' => 'new@example.com', 'role' => 'member']],
    'create api key' => ['POST', '/api-keys', ['name' => 'Zapier']],
]);

it('lets the owner delete a workspace even after the trial ends', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    WorkspaceMember::factory()->create(['user_id' => $owner->user_id, 'role' => 'owner']);
    endTrial($owner->user);

    $this->actingAs($owner->user)->deleteJson("/api/v1/workspaces/{$owner->workspace_id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('workspaces', ['id' => $owner->workspace_id]);
});

it('lets API keys read but not write once the owner has no access', function () {
    $rawKey = 'ptsl_live_16161616161616161616';
    $key = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => ['posts:read', 'posts:write']]);
    endTrial(ownerOf($key->workspace));

    $this->withToken($rawKey)->getJson('/api/v1/posts')->assertOk();
    $this->withToken($rawKey)->postJson('/api/v1/posts', ['content' => 'Hello'])
        ->assertStatus(402)->assertJsonPath('error.code', 'SUBSCRIPTION_REQUIRED');
});

it('keeps account, workspace list, and billing routes available without access', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    endTrial($owner->user);

    $this->actingAs($owner->user)->getJson('/api/v1/me')->assertOk();
    $this->actingAs($owner->user)->getJson('/api/v1/workspaces')->assertOk();
    $this->actingAs($owner->user)->getJson('/api/v1/billing/subscription')->assertOk();
});

it('lets a trial or subscribed user create unlimited workspaces and blocks expired users', function () {
    $user = User::factory()->create();

    foreach (['One', 'Two', 'Three'] as $name) {
        $this->actingAs($user)->postJson('/api/v1/workspaces', ['name' => $name])->assertCreated();
    }

    endTrial($user);
    $this->actingAs($user)->postJson('/api/v1/workspaces', ['name' => 'Four'])
        ->assertStatus(402)->assertJsonPath('error.code', 'SUBSCRIPTION_REQUIRED');
});

it('blocks ownership transfer to a recipient without a trial or subscription', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $target = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id]);
    endTrial($target->user);

    $this->actingAs($owner->user)
        ->postJson("/api/v1/workspaces/{$owner->workspace_id}/members/{$target->id}/transfer-ownership")
        ->assertUnprocessable();

    $this->assertDatabaseHas('workspace_members', ['id' => $owner->id, 'role' => 'owner']);
});

it('requires a verified owner email before a trial workspace connects a social account', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    ownerOf($member->workspace)->forceFill(['email_verified_at' => null])->save();
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        oauthProviders: ['twitter' => new class implements SocialOAuthProvider
        {
            public function authorizationUrl(SocialOAuthAttempt $attempt): string
            {
                return 'https://provider.test/authorize';
            }

            public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
            {
                throw new LogicException('not used');
            }
        }],
    ));

    $this->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/social-accounts/oauth/twitter")
        ->assertForbidden()->assertJsonPath('error.code', 'EMAIL_VERIFICATION_REQUIRED');

    $this->assertDatabaseCount('social_oauth_attempts', 0);
});

it('does not refresh platform tokens for a workspace whose owner has no access', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $connection = SocialConnection::factory()->create([
        'workspace_id' => $owner->workspace_id,
        'provider' => 'x',
        'refresh_token' => 'refresh-1',
        'access_token_expires_at' => now()->subMinute(),
    ]);
    endTrial($owner->user);

    expect(fn () => app(RefreshConnectionToken::class)->execute($owner->workspace, $connection->id))
        ->toThrow(SubscriptionRequired::class);
});
