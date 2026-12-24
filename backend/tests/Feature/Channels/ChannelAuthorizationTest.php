<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Corner Bakery', 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
    ]);
});

/** @return array{0: WorkspaceMember, 1: SocialConnection, 2: Channel} */
function channelWorkspace(string $role): array
{
    $member = WorkspaceMember::factory()->create(['role' => $role]);
    $channel = Channel::factory()->create(['workspace_id' => $member->workspace_id, 'platform' => 'facebook']);
    $connection = SocialConnection::query()->findOrFail(ChannelOfficial::query()->findOrFail($channel->id)->connection_id);

    return [$member, $connection, $channel];
}

/** @return array<string, array{0: string, 1: Closure(string, SocialConnection, Channel): string, 2: array<string, mixed>}> */
function channelWriteRoutes(): array
{
    return [
        'destinations' => ['GET', fn (string $w, SocialConnection $c): string => "/api/v1/workspaces/{$w}/connections/{$c->id}/destinations?platform=facebook", []],
        'add channels' => ['POST', fn (string $w, SocialConnection $c): string => "/api/v1/workspaces/{$w}/connections/{$c->id}/channels", ['platform' => 'facebook', 'external_ids' => ['page-1']]],
        'refresh' => ['POST', fn (string $w, SocialConnection $c): string => "/api/v1/workspaces/{$w}/connections/{$c->id}/refresh", []],
        'remove channel' => ['DELETE', fn (string $w, SocialConnection $c, Channel $ch): string => "/api/v1/workspaces/{$w}/channels/{$ch->id}", []],
        'remove login' => ['DELETE', fn (string $w, SocialConnection $c): string => "/api/v1/workspaces/{$w}/connections/{$c->id}", []],
    ];
}

it('forbids viewers from connecting, adding, refreshing and removing', function (string $method, Closure $url, array $body) {
    [$viewer, $connection, $channel] = channelWorkspace('viewer');

    $this->actingAs($viewer->user)
        ->json($method, $url($viewer->workspace_id, $connection, $channel), $body)
        ->assertForbidden();

    Http::assertNothingSent();
    expect(Channel::query()->count())->toBe(1);
})->with(channelWriteRoutes());

it('lets members connect, add and remove', function (string $method, Closure $url, array $body) {
    [$member, $connection, $channel] = channelWorkspace('member');

    $response = $this->actingAs($member->user)->json($method, $url($member->workspace_id, $connection, $channel), $body);

    // A Facebook login has no refresh token, so a member's refresh gets past authorization and is then refused by the platform rules.
    expect($response->status())->not->toBeIn([401, 403, 404]);
})->with(channelWriteRoutes());

it('lets every member read the channel and connection lists', function (string $role) {
    [$member] = channelWorkspace($role);

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/channels")->assertOk()->assertJsonCount(1, 'data.channels');
    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/connections")->assertOk()->assertJsonCount(1, 'data.connections');
})->with(['owner', 'admin', 'member', 'viewer']);

it('does not find another workspace\'s connections or channels', function (string $method, Closure $url, array $body) {
    [$owner] = channelWorkspace('owner');
    [, $foreignConnection, $foreignChannel] = channelWorkspace('owner');

    $this->actingAs($owner->user)
        ->json($method, $url($owner->workspace_id, $foreignConnection, $foreignChannel), $body)
        ->assertNotFound();

    Http::assertNothingSent();
    expect($foreignChannel->fresh()->deleted_at)->toBeNull()
        ->and($foreignConnection->fresh())->not->toBeNull();
})->with(channelWriteRoutes());

it('keeps other workspaces\' channels and connections out of the lists', function () {
    [$member, $connection, $channel] = channelWorkspace('member');
    channelWorkspace('member');

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/channels")
        ->assertOk()->assertJsonCount(1, 'data.channels')->assertJsonPath('data.channels.0.id', $channel->id);
    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/connections")
        ->assertOk()->assertJsonCount(1, 'data.connections')->assertJsonPath('data.connections.0.id', $connection->id);
});

it('requires a subscription or trial to add channels', function () {
    [$admin, $connection] = channelWorkspace('admin');
    $owner = Workspace::query()->findOrFail($admin->workspace_id)->members()->where('role', 'owner')->firstOrFail()->user;
    User::query()->whereKey($owner->id)->update(['trial_ends_at' => now()->subMinute()]);

    $this->actingAs($admin->user)
        ->postJson("/api/v1/workspaces/{$admin->workspace_id}/connections/{$connection->id}/channels", ['platform' => 'facebook', 'external_ids' => ['page-1']])
        ->assertStatus(402)
        ->assertJsonPath('error.code', 'SUBSCRIPTION_REQUIRED');

    Http::assertNothingSent();
});

it('lets a workspace without a subscription or trial remove channels and logins, but not add them', function () {
    [$admin, $connection, $channel] = channelWorkspace('admin');
    $other = Channel::factory()->create(['workspace_id' => $admin->workspace_id, 'platform' => 'twitter']);
    $owner = Workspace::query()->findOrFail($admin->workspace_id)->members()->where('role', 'owner')->firstOrFail()->user;
    User::query()->whereKey($owner->id)->update(['trial_ends_at' => now()->subMinute()]);
    $workspace = "/api/v1/workspaces/{$admin->workspace_id}";

    $this->actingAs($admin->user)->deleteJson("{$workspace}/channels/{$other->id}")->assertOk();
    $this->actingAs($admin->user)->deleteJson("{$workspace}/connections/{$connection->id}")->assertOk()->assertJsonPath('data.removed_channels', 1);

    [$lapsed, $lapsedConnection] = channelWorkspace('admin');
    $lapsedOwner = Workspace::query()->findOrFail($lapsed->workspace_id)->members()->where('role', 'owner')->firstOrFail()->user;
    User::query()->whereKey($lapsedOwner->id)->update(['trial_ends_at' => now()->subMinute()]);
    $this->actingAs($lapsed->user)
        ->postJson("/api/v1/workspaces/{$lapsed->workspace_id}/connections/{$lapsedConnection->id}/channels", ['platform' => 'facebook', 'external_ids' => ['page-1']])
        ->assertStatus(402)
        ->assertJsonPath('error.code', 'SUBSCRIPTION_REQUIRED');
    Http::assertNothingSent();
});

it('lets a member remove a login another member connected', function () {
    [$member, $connection] = channelWorkspace('member');
    $connector = WorkspaceMember::factory()->create(['workspace_id' => $member->workspace_id, 'role' => 'admin']);
    $connection->update(['connected_by_user_id' => $connector->user_id]);

    $this->actingAs($member->user)
        ->deleteJson("/api/v1/workspaces/{$member->workspace_id}/connections/{$connection->id}")
        ->assertOk();

    expect(SocialConnection::query()->find($connection->id))->toBeNull();
});

it('rate-limits the endpoints that call the network live, per user', function (string $method, Closure $url, array $body, int $limit) {
    [$member, $connection, $channel] = channelWorkspace('member');
    $target = $url($member->workspace_id, $connection, $channel);

    for ($request = 0; $request < $limit; $request++) {
        expect($this->actingAs($member->user)->json($method, $target, $body)->status())->not->toBe(429);
    }

    $this->actingAs($member->user)->json($method, $target, $body)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED')
        ->assertJsonPath('error.type', 'rate_limit_error');

    [$other, $otherConnection, $otherChannel] = channelWorkspace('member');
    // Another user keeps their own budget.
    expect($this->actingAs($other->user)->json($method, $url($other->workspace_id, $otherConnection, $otherChannel), $body)->status())->not->toBe(429);
})->with([
    'destinations' => [...channelWriteRoutes()['destinations'], 30],
    'add channels' => [...channelWriteRoutes()['add channels'], 30],
    'refresh' => [...channelWriteRoutes()['refresh'], 10],
    'remove channel' => [...channelWriteRoutes()['remove channel'], 30],
    'remove login' => [...channelWriteRoutes()['remove login'], 30],
]);

it('keeps the refresh budget separate from the pick-screen budget', function () {
    [$member, $connection] = channelWorkspace('member');
    $workspace = "/api/v1/workspaces/{$member->workspace_id}/connections/{$connection->id}";

    for ($request = 0; $request < 10; $request++) {
        $this->actingAs($member->user)->postJson("{$workspace}/refresh");
    }

    $this->actingAs($member->user)->postJson("{$workspace}/refresh")->assertTooManyRequests();
    $this->actingAs($member->user)->getJson("{$workspace}/destinations?platform=facebook")->assertOk();
});

/** A Pinterest channel in the member's workspace whose boards the provider lists. */
function optionsAuthorizationChannel(WorkspaceMember $member): Channel
{
    Http::fake(['api.pinterest.com/v5/boards*' => ['items' => [['id' => 'board-1', 'name' => 'Recipes']], 'bookmark' => null]]);

    return Channel::factory()->create(['workspace_id' => $member->workspace_id, 'platform' => 'pinterest']);
}

it('lets members list a channel\'s options and forbids viewers', function (string $role, int $status) {
    $member = WorkspaceMember::factory()->create(['role' => $role]);
    $channel = optionsAuthorizationChannel($member);

    $this->actingAs($member->user)
        ->getJson("/api/v1/workspaces/{$member->workspace_id}/channels/{$channel->id}/options/boards")
        ->assertStatus($status);
})->with([
    'viewer' => ['viewer', 403],
    'member' => ['member', 200],
]);

it('does not let an API key read channel options', function () {
    $rawKey = 'ptsl_live_31313131313131313131';
    $apiKey = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => ['accounts:read', 'posts:write']]);
    $channel = Channel::factory()->create(['workspace_id' => $apiKey->workspace_id, 'platform' => 'pinterest']);

    $this->withToken($rawKey)
        ->getJson("/api/v1/workspaces/{$apiKey->workspace_id}/channels/{$channel->id}/options/boards")
        ->assertUnauthorized();

    Http::assertNothingSent();
});

it('rate-limits channel options per user, apart from the pick-screen budget', function () {
    [$member, $connection] = channelWorkspace('member');
    $channel = optionsAuthorizationChannel($member);
    $url = "/api/v1/workspaces/{$member->workspace_id}/channels/{$channel->id}/options/boards";

    for ($request = 0; $request < 60; $request++) {
        $this->actingAs($member->user)->getJson($url)->assertOk();
    }

    $this->actingAs($member->user)->getJson($url)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');

    $other = WorkspaceMember::factory()->create(['workspace_id' => $member->workspace_id, 'role' => 'member']);
    $this->actingAs($other->user)->getJson($url)->assertOk();
    $this->actingAs($member->user)
        ->getJson("/api/v1/workspaces/{$member->workspace_id}/connections/{$connection->id}/destinations?platform=facebook")
        ->assertOk();
});
