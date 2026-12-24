<?php

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Corner Bakery', 'username' => 'cornerbakery', 'picture' => ['data' => ['url' => 'https://cdn.test/bakery.jpg']], 'access_token' => 'page-1-secret-token', 'tasks' => ['CREATE_CONTENT']],
            ['id' => 'page-2', 'name' => 'Read Only Page', 'access_token' => 'page-2-secret-token', 'tasks' => ['ANALYZE']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
    ]);
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->connection = SocialConnection::factory()->create([
        'workspace_id' => $this->member->workspace_id,
        'provider' => 'facebook_login',
        'access_token' => 'user-secret-token',
    ]);
});

it('lists every destination with whether it was already added and why it cannot be published to', function () {
    $added = Channel::factory()->viaConnection($this->connection, ['external_id' => 'page-1'])->create([
        'workspace_id' => $this->member->workspace_id,
        'platform' => 'facebook',
    ]);

    $response = $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->connection->id}/destinations?platform=facebook")
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(2, 'data.destinations');

    expect($response->json('data.destinations.0'))->toBe([
        'external_id' => 'page-1',
        'platform' => 'facebook',
        'kind' => 'page',
        'name' => 'Corner Bakery',
        'handle' => 'cornerbakery',
        'avatar_url' => 'https://cdn.test/bakery.jpg',
        'can_publish' => true,
        'reason' => null,
        'channel_id' => $added->id,
    ])->and($response->json('data.destinations.1'))->toMatchArray([
        'external_id' => 'page-2',
        'can_publish' => false,
        'reason' => 'You need the Create content task on this Page',
        'channel_id' => null,
    ])->and($response->getContent())->not->toContain('user-secret-token', 'page-1-secret-token', 'page-2-secret-token', 'access_token');
});

it('does not count a removed channel as added', function () {
    Channel::factory()->viaConnection($this->connection, ['external_id' => 'page-1'])->create([
        'workspace_id' => $this->member->workspace_id,
        'platform' => 'facebook',
    ])->delete();

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->connection->id}/destinations?platform=facebook")
        ->assertOk()
        ->assertJsonPath('data.destinations.0.channel_id', null);
});

it('refuses a platform the login cannot yield', function (?string $platform) {
    $query = $platform === null ? '' : "?platform={$platform}";

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->connection->id}/destinations{$query}")
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors.platform.0', fn (string $message): bool => $message !== '');

    Http::assertNothingSent();
})->with(['other provider' => ['twitter'], 'unknown' => ['myspace'], 'missing' => [null]]);

it('does not call the network for a platform staff have switched off', function () {
    PlatformSetting::query()->create(['platform' => 'facebook', 'enabled' => false]);

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->connection->id}/destinations?platform=facebook")
        ->assertConflict()
        ->assertJsonPath('error.code', 'PLATFORM_DISABLED');

    Http::assertNothingSent();
});

it('syncs the login\'s channels on that platform from the one listing it shows', function () {
    $listed = Channel::factory()->viaConnection($this->connection, ['external_id' => 'page-1', 'access_token' => 'stale-page-token'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'name' => 'Stale name']);
    $gone = Channel::factory()->viaConnection($this->connection, ['external_id' => 'page-gone'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);
    $returning = Channel::factory()->viaConnection($this->connection, ['external_id' => 'page-2'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'status' => 'lost_access']);
    $instagram = Channel::factory()->viaConnection($this->connection, ['external_id' => 'ig-elsewhere'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram', 'name' => 'Instagram']);

    $response = $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->connection->id}/destinations?platform=facebook")
        ->assertOk();

    expect($response->json('data.destinations.0.channel_id'))->toBe($listed->id)
        ->and($response->json('data.destinations.1.channel_id'))->toBe($returning->id)
        ->and($listed->fresh()->name)->toBe('Corner Bakery')
        ->and(ChannelOfficial::query()->findOrFail($listed->id)->access_token)->toBe('page-1-secret-token')
        ->and($gone->fresh()->status)->toBe(ChannelStatus::LostAccess)
        ->and($returning->fresh()->status)->toBe(ChannelStatus::Active)
        ->and($instagram->fresh()->status)->toBe(ChannelStatus::Active)
        ->and($instagram->fresh()->name)->toBe('Instagram')
        ->and(count(Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/me/accounts'))))->toBe(1);
});

it('shows the pick screen of a workspace without a subscription or trial but syncs nothing', function () {
    $owner = Workspace::query()->findOrFail($this->member->workspace_id)->members()->where('role', 'owner')->firstOrFail()->user;
    User::query()->whereKey($owner->id)->update(['trial_ends_at' => now()->subMinute()]);
    $listed = Channel::factory()->viaConnection($this->connection, ['external_id' => 'page-1', 'access_token' => 'stale-page-token'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'name' => 'Stale name']);
    $gone = Channel::factory()->viaConnection($this->connection, ['external_id' => 'page-gone'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->connection->id}/destinations?platform=facebook")
        ->assertOk()
        ->assertJsonPath('data.destinations.0.channel_id', $listed->id);

    expect($listed->fresh()->name)->toBe('Stale name')
        ->and(ChannelOfficial::query()->findOrFail($listed->id)->access_token)->toBe('stale-page-token')
        ->and($gone->fresh()->status)->toBe(ChannelStatus::Active);
});
