<?php

use App\Exceptions\DomainException;
use App\Modules\Publishing\Actions\BulkUpdatePosts;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('updates only addressed posts atomically', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $first = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id]);
    $second = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id]);
    $untouched = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id]);

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts/bulk-update", [
        'post_ids' => [$first->id, $second->id],
        'updates' => ['status' => 'draft'],
    ])->assertOk()->assertJsonPath('data.updated_count', 2);

    expect($untouched->fresh()->status->value)->toBe('draft')
        ->and(Post::whereKey([$first->id, $second->id])->count())->toBe(2);
});

it('rejects a foreign post before changing any addressed post', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $local = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addMinutes(10)]);
    $foreign = Post::factory()->create();

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts/bulk-update", [
        'post_ids' => [$local->id, $foreign->id], 'updates' => ['status' => 'draft'],
    ])->assertNotFound();
    expect($local->fresh()->status->value)->toBe('scheduled');
});

it('rolls back bulk updates when one selected post is immutable', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $mutable = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addMinutes(10)]);
    $immutable = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'publishing']);

    expect(fn () => app(BulkUpdatePosts::class)->execute($member->user, $member->workspace, [$mutable->id, $immutable->id], ['status' => 'draft']))->toThrow(DomainException::class);
    expect($mutable->fresh()->status->value)->toBe('scheduled');
});

it('bulk deletes only addressed mutable posts', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'admin']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $first = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id]);
    $second = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id]);

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts/bulk-delete", ['post_ids' => [$first->id, $second->id]])
        ->assertOk()->assertJsonPath('data.deleted_count', 2);
    expect(Post::whereKey([$first->id, $second->id])->count())->toBe(0);
});
