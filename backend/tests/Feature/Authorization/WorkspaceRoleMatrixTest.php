<?php

use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(LazilyRefreshDatabase::class);

it('authorizes the complete permission matrix through the workspace policy', function (string $role, string $permission, bool $allowed) {
    $member = WorkspaceMember::factory()->create(['role' => $role]);
    expect(Gate::forUser($member->user)->allows('permission', [$member->workspace, WorkspacePermission::from($permission)]))->toBe($allowed);
})->with('workspace permissions');

it('denies workspace capabilities to non-members even when they own another workspace', function () {
    $actor = WorkspaceMember::factory()->create(['role' => 'owner']);
    $foreign = WorkspaceMember::factory()->create();
    expect(Gate::forUser($actor->user)->allows('permission', [$foreign->workspace, WorkspacePermission::CreatePost]))->toBeFalse();
});

it('enforces ownership-sensitive member changes through policies', function (string $actorRole, string $targetRole, string $newRole, bool $allowed) {
    $actor = WorkspaceMember::factory()->create(['role' => $actorRole]);
    $target = match (true) {
        $targetRole === 'owner' && $actorRole === 'owner' => $actor,
        $targetRole === 'owner' => WorkspaceMember::query()->where('workspace_id', $actor->workspace_id)->where('role', 'owner')->firstOrFail(),
        default => WorkspaceMember::factory()->create(['workspace_id' => $actor->workspace_id, 'role' => $targetRole]),
    };
    expect(Gate::forUser($actor->user)->allows('changeRole', [$target, WorkspaceRole::from($newRole)]))->toBe($allowed);
})->with([
    ['owner', 'member', 'admin', true],
    ['owner', 'admin', 'viewer', true],
    ['owner', 'owner', 'admin', false],
    ['owner', 'member', 'owner', false],
    ['admin', 'member', 'viewer', true],
    ['admin', 'viewer', 'member', true],
    ['admin', 'member', 'admin', false],
    ['admin', 'admin', 'member', false],
    ['admin', 'owner', 'member', false],
    ['member', 'viewer', 'member', false],
    ['viewer', 'member', 'viewer', false],
]);

it('returns 403 and preserves state when a member tries to invite', function () {
    $member = WorkspaceMember::factory()->create();
    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/invitations", [
        'email' => 'invitee@example.com', 'role' => 'viewer',
    ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    $this->assertDatabaseCount('workspace_invitations', 0);
});

it('changes member roles through the endpoint', function () {
    $admin = WorkspaceMember::factory()->create(['role' => 'admin']);
    $target = WorkspaceMember::factory()->create(['workspace_id' => $admin->workspace_id]);
    $this->actingAs($admin->user)->patchJson("/api/v1/workspaces/{$admin->workspace_id}/members/{$target->id}", ['role' => 'viewer'])
        ->assertNoContent();
    $this->assertDatabaseHas('workspace_members', ['id' => $target->id, 'role' => 'viewer']);
});

it('returns 403 when admin promotes or demotes another admin', function (string $oldRole, string $newRole) {
    $admin = WorkspaceMember::factory()->create(['role' => 'admin']);
    $target = WorkspaceMember::factory()->create(['workspace_id' => $admin->workspace_id, 'role' => $oldRole]);
    $this->actingAs($admin->user)->patchJson("/api/v1/workspaces/{$admin->workspace_id}/members/{$target->id}", ['role' => $newRole])
        ->assertForbidden();
    $this->assertDatabaseHas('workspace_members', ['id' => $target->id, 'role' => $oldRole]);
})->with([['member', 'admin'], ['admin', 'viewer']]);

it('applies removal rules without deleting protected memberships', function (string $actorRole, string $targetRole, int $status) {
    $actor = WorkspaceMember::factory()->create(['role' => $actorRole]);
    $target = match (true) {
        $targetRole === 'owner' && $actorRole === 'owner' => $actor,
        $targetRole === 'owner' => WorkspaceMember::query()->where('workspace_id', $actor->workspace_id)->where('role', 'owner')->firstOrFail(),
        default => WorkspaceMember::factory()->create(['workspace_id' => $actor->workspace_id, 'role' => $targetRole]),
    };
    $this->actingAs($actor->user)->deleteJson("/api/v1/workspaces/{$actor->workspace_id}/members/{$target->id}")
        ->assertStatus($status);
    expect(WorkspaceMember::whereKey($target->id)->exists())->toBe($status !== 204);
})->with([
    ['owner', 'admin', 204], ['owner', 'owner', 403], ['admin', 'member', 204],
    ['admin', 'viewer', 204], ['admin', 'admin', 403], ['admin', 'owner', 403],
    ['member', 'viewer', 403], ['viewer', 'member', 403],
]);
