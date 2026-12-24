<?php

use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(LazilyRefreshDatabase::class);

it('returns 422 and keeps the account when password confirmation fails', function () {
    config(['sanctum.stateful' => ['frontend.test']]);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create(['password' => 'correct-password']);
    $this->actingAs($user, 'web');

    $this->withHeader('Origin', 'https://frontend.test')
        ->deleteJson('/api/v1/me', ['password' => 'wrong-password'])
        ->assertUnprocessable()
        ->assertJsonPath(
            'error.details.errors.password.0',
            'The provided password does not match your current password.',
        );

    $this->assertModelExists($user);
});

it('deletes the account and logs out the current session after explicit confirmation', function () {
    config(['sanctum.stateful' => ['frontend.test']]);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create(['password' => 'correct-password']);
    $this->actingAs($user, 'web');

    $this->withHeader('Origin', 'https://frontend.test')
        ->deleteJson('/api/v1/me', ['password' => 'correct-password'])
        ->assertNoContent();

    $this->assertModelMissing($user);
    $this->assertGuest('web');
});

it('rolls back account deletion when a post-delete operation fails', function () {
    config(['sanctum.stateful' => ['frontend.test']]);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create(['password' => 'correct-password']);
    $event = 'eloquent.deleted: '.$userClass;
    Event::listen($event, fn (): never => throw new RuntimeException('post-delete failure'));
    $this->actingAs($user, 'web');

    try {
        $this->withHeader('Origin', 'https://frontend.test')
            ->deleteJson('/api/v1/me', ['password' => 'correct-password'])
            ->assertInternalServerError();
    } finally {
        Event::forget($event);
    }

    $this->assertModelExists($user);
});

it('deletes every workspace the user owns, including other members access, and keeps workspaces owned by others', function () {
    config(['sanctum.stateful' => ['frontend.test']]);
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $owner->user->update(['password' => 'correct-password']);
    $teammate = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id, 'role' => 'admin']);
    $elsewhere = WorkspaceMember::factory()->create(['user_id' => $owner->user_id, 'role' => 'member']);

    $this->actingAs($owner->user)->withHeader('Origin', 'https://frontend.test')->deleteJson('/api/v1/me', ['password' => 'correct-password'])
        ->assertNoContent();

    $this->assertModelMissing($owner->user);
    $this->assertDatabaseMissing('workspaces', ['id' => $owner->workspace_id]);
    $this->assertModelMissing($teammate);
    $this->assertModelExists($teammate->user);
    $this->assertDatabaseHas('workspaces', ['id' => $elsewhere->workspace_id]);
    $this->assertModelMissing($elsewhere);
    $this->assertGuest('web');
});

it('deletes non-owner memberships atomically with the account without removing other members', function () {
    config(['sanctum.stateful' => ['frontend.test']]);
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $member = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id, 'role' => 'admin']);
    $user = $member->user;
    $user->update(['password' => 'correct-password']);
    $invitation = WorkspaceInvitation::factory()->create(['workspace_id' => $owner->workspace_id, 'invited_by' => $user->id]);
    $invitee = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id, 'invited_by' => $user->id]);

    $this->actingAs($user)->withHeader('Origin', 'https://frontend.test')->deleteJson('/api/v1/me', ['password' => 'correct-password'])->assertNoContent();

    $this->assertModelMissing($user);
    $this->assertModelMissing($member);
    $this->assertModelExists($owner);
    $this->assertDatabaseHas('workspace_invitations', ['id' => $invitation->id, 'invited_by' => null]);
    $this->assertDatabaseHas('workspace_members', ['id' => $invitee->id, 'invited_by' => null]);
    $this->assertGuest('web');
});

it('restores non-owner memberships if account deletion fails later in the transaction', function () {
    config(['sanctum.stateful' => ['frontend.test']]);
    $member = WorkspaceMember::factory()->create();
    $user = $member->user;
    $user->update(['password' => 'correct-password']);
    $event = 'eloquent.deleted: '.get_class($user);
    Event::listen($event, fn (): never => throw new RuntimeException('post-delete failure'));

    try {
        $this->actingAs($user)->withHeader('Origin', 'https://frontend.test')->deleteJson('/api/v1/me', ['password' => 'correct-password'])->assertInternalServerError();
    } finally {
        Event::forget($event);
    }

    $this->assertModelExists($user);
    $this->assertModelExists($member);
});
