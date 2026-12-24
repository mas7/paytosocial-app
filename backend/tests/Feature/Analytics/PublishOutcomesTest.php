<?php

use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $this->twitter = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
    $this->linkedin = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin']);
});

function outcome(WorkspaceMember $member, Channel $account, string $status, ?string $publishedAt, ?string $activityAt = null): PublishingTarget
{
    $post = Post::factory()->create(['workspace_id' => $member->workspace_id, 'user_id' => $member->user_id]);

    return PublishingTarget::factory()->create([
        'post_id' => $post->id,
        'channel_id' => $account->id,
        'status' => $status,
    ])->forceFill([
        'published_at' => $publishedAt === null ? null : CarbonImmutable::parse($publishedAt),
        'last_activity_at' => $activityAt === null ? null : CarbonImmutable::parse($activityAt),
    ]);
}

it('lists each account outcome in the range with when it happened', function () {
    tap(outcome($this->member, $this->twitter, 'published', '2026-10-05T09:30:00Z'))->save();
    tap(outcome($this->member, $this->linkedin, 'failed', null, '2026-10-06T14:00:00Z'))->save();
    tap(outcome($this->member, $this->twitter, 'published', '2026-09-01T09:00:00Z'))->save();
    tap(outcome($this->member, $this->twitter, 'pending', null))->save();
    tap(outcome($this->member, $this->linkedin, 'reconciliation_required', null, '2026-10-07T10:00:00Z'))->save();

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/analytics/outcomes?from=2026-10-01T00:00:00Z&to=2026-10-31T23:59:59Z")
        ->assertOk()
        ->assertExactJson(['success' => true, 'data' => ['events' => [
            ['t' => '2026-10-05T09:30:00+00:00', 'kind' => 'published', 'platform' => 'twitter'],
            ['t' => '2026-10-06T14:00:00+00:00', 'kind' => 'failed', 'platform' => 'linkedin'],
        ]]]);
});

it('only shows outcomes from the requested workspace', function () {
    $other = WorkspaceMember::factory()->create(['role' => 'owner']);
    $foreign = Channel::factory()->create(['workspace_id' => $other->workspace_id, 'platform' => 'twitter']);
    tap(outcome($other, $foreign, 'published', '2026-10-05T09:30:00Z'))->save();

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/analytics/outcomes?from=2026-10-01T00:00:00Z&to=2026-10-31T23:59:59Z")
        ->assertOk()
        ->assertJsonPath('data.events', []);

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$other->workspace_id}/analytics/outcomes?from=2026-10-01T00:00:00Z&to=2026-10-31T23:59:59Z")
        ->assertNotFound();
});

it('requires a range of at most a year', function () {
    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/analytics/outcomes?from=2025-01-01T00:00:00Z&to=2026-10-31T00:00:00Z")
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors.to.0', 'The range can be at most 366 days.');

    $this->actingAs($this->member->user)
        ->getJson("/api/v1/workspaces/{$this->member->workspace_id}/analytics/outcomes")
        ->assertUnprocessable();
});
