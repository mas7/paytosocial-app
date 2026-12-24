<?php

use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->owner->user->forceFill(['name' => 'Olivia Owner', 'email' => 'olivia@example.com'])->save();
    $this->member = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'member']);
});

function plan(WorkspaceMember $viewer, string $workspaceId)
{
    return test()->actingAs($viewer->user)->getJson("/api/v1/workspaces/{$workspaceId}/plan");
}

it('shows a member the owner plan that covers the workspace', function () {
    plan($this->member, $this->owner->workspace_id)
        ->assertOk()
        ->assertJsonPath('data.owner', ['name' => 'Olivia Owner', 'email' => 'olivia@example.com'])
        ->assertJsonPath('data.plan.status', 'trialing')
        ->assertJsonPath('data.plan.on_trial', true)
        ->assertJsonPath('data.can_publish', true)
        ->assertJsonPath('data.blocked_reason', null)
        ->assertJsonMissingPath('data.plan.can_manage');
});

it('explains that publishing is paused when the owner plan has ended', function () {
    $this->owner->user->forceFill(['trial_ends_at' => now()->subDay()])->save();

    plan($this->member, $this->owner->workspace_id)
        ->assertOk()
        ->assertJsonPath('data.plan.status', 'trial_expired')
        ->assertJsonPath('data.can_publish', false)
        ->assertJsonPath('data.blocked_reason', 'subscription_required');
});

it('asks a trial owner to verify their email before publishing', function () {
    $this->owner->user->forceFill(['email_verified_at' => null])->save();

    plan($this->owner, $this->owner->workspace_id)
        ->assertOk()
        ->assertJsonPath('data.can_publish', false)
        ->assertJsonPath('data.blocked_reason', 'email_verification_required');
});

it('is only visible to members of the workspace', function () {
    $outsider = WorkspaceMember::factory()->create(['role' => 'owner']);

    plan($outsider, $this->owner->workspace_id)->assertNotFound();
});
