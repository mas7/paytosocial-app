<?php

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

it('returns 401 when listing workspaces without authentication', function () {
    $this->getJson('/api/v1/workspaces')->assertUnauthorized();
});

it('lists only memberships with the caller role in stable order without workspace resolution', function (string $role) {
    $user = User::factory()->create();
    $first = WorkspaceMember::factory()->create(['user_id' => $user->id, 'role' => $role]);
    $second = WorkspaceMember::factory()->create(['user_id' => $user->id, 'role' => $role]);
    $foreign = WorkspaceMember::factory()->create();

    $this->actingAs($user)->withHeader('X-Workspace-ID', $foreign->workspace_id)->getJson('/api/v1/workspaces')
        ->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $first->workspace_id)
        ->assertJsonPath('data.1.id', $second->workspace_id)
        ->assertJsonPath('data.0.role', $role)->assertJsonPath('data.1.role', $role);
})->with(['owner', 'admin', 'member', 'viewer']);

it('returns an empty workspace list for a user without memberships', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/workspaces')->assertOk()->assertJsonPath('data', []);
});

it('returns 401 for unauthenticated workspace requests', function () {
    $this->getJson('/api/v1/workspaces/'.Str::uuid().'/team')->assertUnauthorized();
});

it('returns identical 404 errors for unknown and non-member workspaces', function () {
    $workspace = Workspace::factory()->create();
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/team")
        ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    $this->getJson('/api/v1/workspaces/'.Str::uuid().'/team')
        ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
});

it('resolves workspace and membership from a header without accepting a cookie as authority', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    Route::middleware(['api', 'auth:sanctum', 'workspace'])->get('/api/v1/context', fn () => [
        'workspace' => request()->attributes->get('workspace')->id,
        'membership' => request()->attributes->get('workspace_membership')->id,
    ]);

    $this->actingAs($member->user)->withHeader('X-Workspace-ID', $member->workspace_id)
        ->getJson('/api/v1/context')->assertOk()
        ->assertJsonPath('workspace', $member->workspace_id)
        ->assertJsonPath('membership', $member->id);
});

it('returns 422 for a route and header mismatch even if the addressed workspace is unknown', function () {
    $this->actingAs(User::factory()->create())->withHeader('X-Workspace-ID', (string) Str::uuid())
        ->getJson('/api/v1/workspaces/'.Str::uuid().'/team')
        ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');
});

it('returns 404 for nested members outside the addressed workspace', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $foreign = WorkspaceMember::factory()->create();
    $this->actingAs($owner->user)
        ->patchJson("/api/v1/workspaces/{$owner->workspace_id}/members/{$foreign->id}", ['role' => 'viewer'])
        ->assertNotFound();
    $this->assertDatabaseHas('workspace_members', ['id' => $foreign->id, 'role' => 'member']);
});

it('allows membership reads for every role', function (string $role) {
    $member = WorkspaceMember::factory()->create(['role' => $role]);
    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}")
        ->assertOk()->assertJsonPath('data.id', $member->workspace_id);
})->with(['owner', 'admin', 'member', 'viewer']);

it('returns stable joined team data without query growth', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->actingAs($owner->user);
    $this->getJson("/api/v1/workspaces/{$owner->workspace_id}/team")->assertOk();
    $counts = [];
    foreach ([1, 10, 50] as $size) {
        WorkspaceMember::factory()->count($size - WorkspaceMember::where('workspace_id', $owner->workspace_id)->count())
            ->create(['workspace_id' => $owner->workspace_id]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->getJson("/api/v1/workspaces/{$owner->workspace_id}/team");
        $counts[] = count(DB::getQueryLog());
        DB::disableQueryLog();
        $response->assertOk()->assertJsonCount($size, 'data.members');
        $ids = array_column($response->json('data.members'), 'id');
        $sorted = $ids;
        sort($sorted);
        expect($ids)->toBe($sorted);
        expect($response->getContent())->not->toContain('password', 'remember_token');
    }
    expect($counts[1])->toBe($counts[0]);
    expect($counts[2])->toBe($counts[0]);
});
