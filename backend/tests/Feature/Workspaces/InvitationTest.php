<?php

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\WorkspaceInvitationNotification;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(LazilyRefreshDatabase::class);

it('rejects normalized invitation conflicts for both creation and expired reissue', function (string $operation, string $conflict) {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $email = 'invitee@example.com';
    if ($conflict === 'member') {
        WorkspaceMember::factory()->create([
            'workspace_id' => $owner->workspace_id, 'user_id' => User::factory()->create(['email' => $email])->id,
        ]);
    } else {
        WorkspaceInvitation::factory()->create(['workspace_id' => $owner->workspace_id, 'email' => $email]);
    }
    $expired = WorkspaceInvitation::factory()->create([
        'workspace_id' => $owner->workspace_id, 'email' => $email, 'status' => 'expired', 'expires_at' => now()->subDay(),
    ]);
    $count = WorkspaceInvitation::count();

    $url = "/api/v1/workspaces/{$owner->workspace_id}/invitations";
    if ($operation === 'reissue') {
        $url .= "/{$expired->id}/reissue";
    }
    $this->actingAs($owner->user)->postJson($url, ['email' => 'INVITEE@EXAMPLE.COM', 'role' => 'member'])
        ->assertConflict();
    $this->assertDatabaseCount('workspace_invitations', $count);
    $this->assertDatabaseHas('workspace_invitations', ['id' => $expired->id, 'status' => 'expired', 'token_hash' => $expired->token_hash]);
})->with([['create', 'member'], ['create', 'pending'], ['reissue', 'member'], ['reissue', 'pending']]);

it('allows a new invitation when only expired pending tokens exist', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    WorkspaceInvitation::factory()->create([
        'workspace_id' => $owner->workspace_id, 'email' => 'invitee@example.com', 'expires_at' => now()->subDay(),
    ]);
    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations", [
        'email' => 'invitee@example.com', 'role' => 'viewer',
    ])->assertCreated();
    $this->assertDatabaseCount('workspace_invitations', 2);
});

it('invalidates spare legacy tokens so a removed member cannot rejoin', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $user = User::factory()->create();
    $first = WorkspaceInvitation::factory()->create([
        'workspace_id' => $owner->workspace_id, 'email' => $user->email, 'token_hash' => hash('sha256', 'first-token'),
    ]);
    $spare = WorkspaceInvitation::factory()->create([
        'workspace_id' => $owner->workspace_id, 'email' => $user->email, 'token_hash' => hash('sha256', 'spare-token'),
    ]);
    $this->actingAs($user)->postJson('/api/v1/invitations/accept', ['token' => 'first-token'])->assertOk();
    $membership = WorkspaceMember::where('workspace_id', $owner->workspace_id)->where('user_id', $user->id)->firstOrFail();
    $this->actingAs($owner->user)->deleteJson("/api/v1/workspaces/{$owner->workspace_id}/members/{$membership->id}")->assertNoContent();

    $this->actingAs($user)->postJson('/api/v1/invitations/accept', ['token' => 'spare-token'])->assertNotFound();
    $this->assertDatabaseHas('workspace_invitations', ['id' => $first->id, 'status' => 'accepted']);
    $this->assertDatabaseHas('workspace_invitations', ['id' => $spare->id, 'status' => 'cancelled']);
    $this->assertDatabaseMissing('workspace_members', ['workspace_id' => $owner->workspace_id, 'user_id' => $user->id]);
});

it('persists a normalized invitation and returns an opaque token only on creation', function () {
    Notification::fake();
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $response = $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations", [
        'email' => 'INVITEE@EXAMPLE.COM', 'role' => 'admin',
    ])->assertCreated()->assertJsonPath('data.email', 'invitee@example.com');
    $token = $response->json('token');
    expect($token)->toBeString()->toHaveLength(64);
    $invite = WorkspaceInvitation::firstOrFail();
    expect($invite->getAttribute('invited_by'))->toBe($owner->user_id);
    expect($invite->token_hash)->toBe(hash('sha256', $token));
    expect($invite->toJson())->not->toContain($token, 'token_hash');
    Notification::assertSentOnDemandTimes(WorkspaceInvitationNotification::class, 1);
});

it('accepts the invitation once for the authenticated normalized email', function () {
    $user = User::factory()->create(['email' => 'INVITEE@EXAMPLE.COM']);
    $inviter = User::factory()->create();
    $invite = WorkspaceInvitation::factory()->create(['email' => 'invitee@example.com', 'role' => 'viewer', 'invited_by' => $inviter->id, 'token_hash' => hash('sha256', 'bearer-token')]);
    $this->actingAs($user)->postJson('/api/v1/invitations/accept', ['token' => 'bearer-token'])
        ->assertOk()->assertJsonPath('data.id', $invite->workspace_id);
    $this->assertDatabaseHas('workspace_members', ['workspace_id' => $invite->workspace_id, 'user_id' => $user->id, 'role' => 'viewer', 'invited_by' => $inviter->id]);
    expect($invite->fresh()->accepted_at)->not->toBeNull();
    expect($invite->fresh()->status)->toBe('accepted');
    $this->postJson('/api/v1/invitations/accept', ['token' => 'bearer-token'])->assertNotFound();
    $this->assertDatabaseCount('workspace_members', 1);
});

it('rejects cancelled and expired-status invitations even with a future deadline', function (string $status) {
    $user = User::factory()->create();
    $invite = WorkspaceInvitation::factory()->create([
        'email' => $user->email, 'status' => $status, 'expires_at' => now()->addDay(),
        'token_hash' => hash('sha256', 'bearer-token'),
    ]);
    $this->actingAs($user)->postJson('/api/v1/invitations/accept', ['token' => 'bearer-token'])->assertNotFound();
    $this->assertDatabaseCount('workspace_members', 0);
    expect($invite->fresh()->accepted_at)->toBeNull();
})->with(['cancelled', 'expired', 'accepted']);

it('returns safe pending invitations and membership provenance in the team overview', function () {
    $this->freezeTime();
    $owner = WorkspaceMember::factory()->create(['role' => 'owner', 'joined_at' => now()->subDays(2)]);
    $pending = WorkspaceInvitation::factory()->create(['workspace_id' => $owner->workspace_id, 'status' => 'pending']);
    WorkspaceInvitation::factory()->create(['workspace_id' => $owner->workspace_id, 'status' => 'cancelled']);
    $response = $this->actingAs($owner->user)->getJson("/api/v1/workspaces/{$owner->workspace_id}/team")
        ->assertOk()->assertJsonCount(1, 'data.invitations')
        ->assertJsonPath('data.invitations.0.id', $pending->id)
        ->assertJsonPath('data.members.0.joined_at', now()->subDays(2)->toIso8601String());
    expect($response->getContent())->not->toContain('token_hash');
});

it('cancels a pending invitation without deleting its history and rejects its token', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $user = User::factory()->create();
    $invite = WorkspaceInvitation::factory()->create([
        'workspace_id' => $owner->workspace_id, 'email' => $user->email, 'token_hash' => hash('sha256', 'bearer-token'),
    ]);
    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations/{$invite->id}/cancel")
        ->assertNoContent();
    $this->assertDatabaseHas('workspace_invitations', ['id' => $invite->id, 'status' => 'cancelled']);
    $this->actingAs($user)->postJson('/api/v1/invitations/accept', ['token' => 'bearer-token'])->assertNotFound();
});

it('reissues an invitation by rotating the token and expiry and emails the new link once', function () {
    Notification::fake();
    $this->freezeTime();
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $user = User::factory()->create();
    $invite = WorkspaceInvitation::factory()->create([
        'workspace_id' => $owner->workspace_id, 'email' => $user->email,
        'token_hash' => hash('sha256', 'old-token'), 'expires_at' => now()->subDay(), 'status' => 'expired',
    ]);
    $response = $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations/{$invite->id}/reissue")
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $token = $response->json('token');
    expect($invite->fresh()->token_hash)->toBe(hash('sha256', $token));
    expect($invite->fresh()->expires_at->toIso8601String())->toBe(now()->addDays(7)->toIso8601String());
    $this->actingAs($user)->postJson('/api/v1/invitations/accept', ['token' => 'old-token'])->assertNotFound();
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk();
    Notification::assertSentOnDemandTimes(WorkspaceInvitationNotification::class, 1);
});

it('returns 403 for unprivileged invitation management and 404 for a foreign invitation', function () {
    $member = WorkspaceMember::factory()->create();
    $invite = WorkspaceInvitation::factory()->create(['workspace_id' => $member->workspace_id]);
    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/invitations/{$invite->id}/cancel")
        ->assertForbidden();
    $other = WorkspaceMember::factory()->create(['role' => 'owner', 'user_id' => $member->user_id]);
    $this->postJson("/api/v1/workspaces/{$other->workspace_id}/invitations/{$invite->id}/reissue")->assertNotFound();
    $this->assertDatabaseHas('workspace_invitations', ['id' => $invite->id, 'status' => 'pending']);
});

it('returns 409 when an invitation mutation conflicts with its terminal state', function (string $status, string $operation) {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $invite = WorkspaceInvitation::factory()->create(['workspace_id' => $owner->workspace_id, 'status' => $status]);
    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations/{$invite->id}/{$operation}")
        ->assertConflict();
    $this->assertDatabaseHas('workspace_invitations', ['id' => $invite->id, 'status' => $status]);
})->with([['accepted', 'reissue'], ['cancelled', 'reissue'], ['accepted', 'cancel']]);

it('returns 404 without membership for invalid expired or wrong-email invitations', function (string $token, string $email, bool $expired) {
    $this->freezeTime();
    $invite = WorkspaceInvitation::factory()->create([
        'email' => 'invitee@example.com', 'token_hash' => hash('sha256', 'bearer-token'),
        'expires_at' => $expired ? now() : now()->addDay(),
    ]);
    $this->actingAs(User::factory()->create(['email' => $email]))
        ->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound();
    $this->assertDatabaseCount('workspace_members', 0);
    expect($invite->fresh()->accepted_at)->toBeNull();
})->with([
    ['invalid', 'invitee@example.com', false],
    ['bearer-token', 'invitee@example.com', true],
    ['bearer-token', 'other@example.com', false],
]);

it('returns 401 for unauthenticated invitation acceptance', function () {
    $this->postJson('/api/v1/invitations/accept', ['token' => 'bearer-token'])->assertUnauthorized();
});

it('rejects owner invitations and invalid emails at the HTTP boundary', function (array $payload, string $field) {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations", $payload)
        ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['errors' => [$field]]]]);
    $this->assertDatabaseCount('workspace_invitations', 0);
})->with([
    [['email' => 'invitee@example.com', 'role' => 'owner'], 'role'],
    [['email' => 'invalid', 'role' => 'viewer'], 'email'],
]);

it('returns 403 when an admin invites an admin', function () {
    $admin = WorkspaceMember::factory()->create(['role' => 'admin']);
    $this->actingAs($admin->user)->postJson("/api/v1/workspaces/{$admin->workspace_id}/invitations", [
        'email' => 'invitee@example.com', 'role' => 'admin',
    ])->assertForbidden();
    $this->assertDatabaseCount('workspace_invitations', 0);
});

it('enforces invitation roles excluding owner in PostgreSQL', function () {
    $invite = WorkspaceInvitation::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('workspace_invitations')->where('id', $invite->id)->update(['role' => 'owner'])))
        ->toThrow(QueryException::class);
    $this->assertDatabaseHas('workspace_invitations', ['id' => $invite->id, 'role' => 'member']);
});

it('rolls back membership when marking the invitation accepted fails', function () {
    $user = User::factory()->create(['email' => 'invitee@example.com']);
    $invite = WorkspaceInvitation::factory()->create(['email' => $user->email, 'token_hash' => hash('sha256', 'bearer-token')]);
    DB::statement("CREATE FUNCTION task7_reject_acceptance() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'acceptance unavailable'; END $$");
    DB::statement('CREATE TRIGGER task7_reject_acceptance BEFORE UPDATE ON workspace_invitations FOR EACH ROW EXECUTE FUNCTION task7_reject_acceptance()');
    $this->actingAs($user)->postJson('/api/v1/invitations/accept', ['token' => 'bearer-token'])->assertServerError();
    $this->assertDatabaseCount('workspace_members', 0);
    expect($invite->fresh()->accepted_at)->toBeNull();
});

it('returns 409 without changing role or consuming the invitation for an existing member', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $invite = WorkspaceInvitation::factory()->create([
        'workspace_id' => $member->workspace_id, 'email' => $member->user->email,
        'role' => 'admin', 'token_hash' => hash('sha256', 'bearer-token'),
    ]);
    $this->actingAs($member->user)->postJson('/api/v1/invitations/accept', ['token' => 'bearer-token'])->assertConflict();
    $this->assertDatabaseHas('workspace_members', ['id' => $member->id, 'role' => 'viewer']);
    expect($invite->fresh()->accepted_at)->toBeNull();
});
