<?php

use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('returns calendar posts in stable scheduled order and date range', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $later = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'scheduled', 'scheduled_for' => '2026-09-20 12:00:00+00']);
    $earlier = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'scheduled', 'scheduled_for' => '2026-09-10 12:00:00+00']);
    Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'draft']);

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/calendar?from=2026-09-01&to=2026-09-30")
        ->assertOk()->assertJsonCount(2, 'posts')->assertJsonPath('posts.0.id', $earlier->id)->assertJsonPath('posts.1.id', $later->id);
});
