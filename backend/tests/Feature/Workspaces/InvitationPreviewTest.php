<?php

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->owner->user->forceFill(['name' => 'Olivia Owner'])->save();
    $this->owner->workspace->forceFill(['name' => 'Acme Studio'])->save();
    Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'linkedin']);
    $this->invitation = WorkspaceInvitation::factory()->create([
        'workspace_id' => $this->owner->workspace_id,
        'invited_by' => $this->owner->user_id,
        'email' => 'new.person@example.com',
        'role' => 'member',
        'token_hash' => hash('sha256', 'preview-token-123'),
        'expires_at' => now()->addDays(3),
    ]);
    $this->invitee = User::factory()->create(['email' => 'new.person@example.com']);
});

it('previews an invitation for a signed-in person holding its link', function () {
    $this->actingAs($this->invitee)->getJson('/api/v1/invitations/preview-token-123')
        ->assertOk()
        ->assertJsonPath('data.workspace_name', 'Acme Studio')
        ->assertJsonPath('data.inviter_name', 'Olivia Owner')
        ->assertJsonPath('data.email', 'new.person@example.com')
        ->assertJsonPath('data.role', 'member')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.member_count', 1)
        ->assertJsonPath('data.connected_platforms', ['linkedin', 'twitter'])
        ->assertJsonMissingPath('data.token_hash')
        ->assertJsonMissingPath('data.workspace_id');
});

it('reports an expired invitation as expired', function () {
    $this->invitation->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->actingAs($this->invitee)->getJson('/api/v1/invitations/preview-token-123')
        ->assertOk()->assertJsonPath('data.status', 'expired');
});

it('does not find unknown tokens and requires sign-in', function () {
    $this->actingAs($this->invitee)->getJson('/api/v1/invitations/not-a-real-token')->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/invitations/preview-token-123')->assertUnauthorized();
});
