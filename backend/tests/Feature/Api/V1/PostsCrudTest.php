<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

it('creates and lists posts for every content-capable workspace role', function (string $role) {
    $member = WorkspaceMember::factory()->create(['role' => $role]);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts", [
        'content' => 'Launch day',
        'targets' => [['channel_id' => $account->id]],
    ])->assertCreated()->assertJsonPath('data.status', 'draft');

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/posts")
        ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.posts.0.content', 'Launch day');
})->with(['owner', 'admin', 'member']);

it('rejects viewers and enforces the five minute scheduling lead time', function () {
    $viewer = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $account = Channel::factory()->create(['workspace_id' => $viewer->workspace_id]);

    $this->actingAs($viewer->user)->postJson("/api/v1/workspaces/{$viewer->workspace_id}/posts", [
        'content' => 'Nope', 'targets' => [['channel_id' => $account->id]],
    ])->assertForbidden();

    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts", [
        'content' => 'Too soon', 'targets' => [['channel_id' => $account->id]],
        'scheduled_for' => now()->addMinutes(4)->toIso8601String(),
    ])->assertUnprocessable();
});

it('conceals foreign social accounts and posts', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $foreignAccount = Channel::factory()->create();
    $foreignPost = Post::factory()->forChannel($foreignAccount)->create(['workspace_id' => $foreignAccount->workspace_id]);

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts", [
        'content' => 'Cross tenant', 'targets' => [['channel_id' => $foreignAccount->id]],
    ])->assertNotFound();
    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/posts/{$foreignPost->id}")->assertNotFound();
});

it('updates drafts and scheduled posts but not publishing or published posts', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $post = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'user_id' => $member->user_id]);

    $this->actingAs($member->user)->patchJson("/api/v1/workspaces/{$member->workspace_id}/posts/{$post->id}", [
        'content' => 'Updated', 'scheduled_for' => now()->addMinutes(6)->toIso8601String(),
    ])->assertOk()->assertJsonPath('data.status', 'scheduled');

    $post->update(['status' => PostStatus::Published]);
    $this->actingAs($member->user)->patchJson("/api/v1/workspaces/{$member->workspace_id}/posts/{$post->id}", ['content' => 'Nope'])->assertConflict();
});

it('deletes only mutable posts', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'admin']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $draft = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id]);
    $published = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'published']);

    $this->actingAs($member->user)->deleteJson("/api/v1/workspaces/{$member->workspace_id}/posts/{$draft->id}")->assertOk();
    $this->actingAs($member->user)->deleteJson("/api/v1/workspaces/{$member->workspace_id}/posts/{$published->id}")->assertConflict();
});

it('supports the external API-key post contract', function () {
    $rawKey = 'ptsl_live_30303030303030303030';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['posts:read', 'posts:write'],
    ]);
    $account = Channel::factory()->create(['workspace_id' => $key->workspace_id]);

    $this->withToken($rawKey)->postJson('/api/v1/posts', [
        'content' => 'API post', 'targets' => [['channel_id' => $account->id]],
    ])->assertCreated()->assertJsonPath('data.workspace_id', $key->workspace_id);
});

it('lists more than one thousand posts without an arbitrary row cap', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    $timestamp = now();
    $rows = collect(range(1, 1001))->map(fn (): array => [
        'id' => (string) Str::uuid(),
        'user_id' => $member->user_id,
        'workspace_id' => $member->workspace_id,
        'content' => 'Bulk row',
        'media_urls' => '[]',
        'status' => 'draft',
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ])->all();
    DB::table('posts')->insert($rows);

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/posts?limit=100")
        ->assertOk()->assertJsonPath('data.pagination.total', 1001)->assertJsonPath('data.pagination.total_pages', 11);
});

it('uses explicit query-builder filters and sorts for list reads', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'draft']);
    $published = Post::factory()->forChannel($account)->create(['workspace_id' => $member->workspace_id, 'status' => 'published']);

    $this->actingAs($member->user)
        ->getJson("/api/v1/workspaces/{$member->workspace_id}/posts?filter[status]=published&sort=-created_at")
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.posts.0.id', $published->id);
});
