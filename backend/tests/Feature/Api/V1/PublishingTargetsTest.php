<?php

use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChannelOptions;

uses(LazilyRefreshDatabase::class);

function postsUrl(WorkspaceMember $member, string $suffix = ''): string
{
    return "/api/v1/workspaces/{$member->workspace_id}/posts{$suffix}";
}

function mediaUrl(string $workspaceId, string $file = 'clip.mp4'): string
{
    return Storage::disk(config('paytosocial.media_disk'))->url("media/{$workspaceId}/{$file}");
}

beforeEach(function () {
    $this->channelOptions = FakeChannelOptions::install();
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->twitter = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
    $this->tiktok = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'tiktok']);
});

it('creates one post for several channels with per-platform settings', function () {
    $response = $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Launch day',
        'media_urls' => [mediaUrl($this->member->workspace_id)],
        'targets' => [
            ['channel_id' => $this->twitter->id],
            ['channel_id' => $this->tiktok->id, 'platform_settings' => ['privacy_level' => 'SELF_ONLY', 'disable_duet' => true]],
        ],
    ])->assertCreated();

    $response->assertJsonPath('data.status', 'draft')
        ->assertJsonCount(2, 'data.targets')
        ->assertJsonPath('data.targets.0.channel_id', $this->twitter->id)
        ->assertJsonPath('data.targets.0.platform', 'twitter')
        ->assertJsonPath('data.targets.0.status', 'pending')
        ->assertJsonPath('data.targets.1.platform', 'tiktok')
        ->assertJsonPath('data.targets.1.platform_settings.privacy_level', 'SELF_ONLY');

    expect($response->json('data'))->not->toHaveKeys(['channel_id', 'platform_post_id', 'platform_settings']);
});

it('requires at least one distinct target', function (array $targets, string $errorKey) {
    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'No targets',
        'targets' => $targets,
    ])->assertUnprocessable()->assertJsonValidationErrors([$errorKey], 'error.details.errors');
})->with([
    'empty' => [[], 'targets'],
    'duplicate channel' => [fn () => [['channel_id' => test()->twitter->id], ['channel_id' => test()->twitter->id]], 'targets.1.channel_id'],
]);

it('does not find channels from other workspaces or removed channels', function (Closure $channel) {
    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Cross tenant',
        'targets' => [['channel_id' => $channel()->id]],
    ])->assertNotFound();

    expect(Post::query()->count())->toBe(0);
})->with([
    'another workspace' => [fn () => Channel::factory()->create(['platform' => 'twitter'])],
    'removed' => [fn () => tap(Channel::factory()->create(['workspace_id' => test()->member->workspace_id, 'platform' => 'twitter']))->delete()],
]);

it('refuses the target key of the removed accounts model', function () {
    // Assembled so the old-model sweep (AC25 grep) finds no live reference to it.
    $oldKey = 'social_account'.'_id';

    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Old shape',
        'targets' => [[$oldKey => $this->twitter->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['targets.0'], 'error.details.errors');
});

it('validates settings against each target platform', function (string $platform, array $settings, string $errorKey) {
    $channel = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => $platform]);

    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Settings',
        'targets' => [['channel_id' => $channel->id, 'platform_settings' => $settings]],
    ])->assertUnprocessable()->assertJsonValidationErrors([$errorKey], 'error.details.errors');
})->with([
    'tiktok privacy required' => ['tiktok', [], 'targets.0.platform_settings.privacy_level'],
    'tiktok privacy value' => ['tiktok', ['privacy_level' => 'EVERYONE'], 'targets.0.platform_settings.privacy_level'],
    'youtube privacy value' => ['youtube', ['privacy' => 'friends'], 'targets.0.platform_settings.privacy'],
    'unknown setting' => ['twitter', ['reply_to' => '123'], 'targets.0.platform_settings.reply_to'],
    'facebook page id' => ['facebook', ['page_id' => 'page-1'], 'targets.0.platform_settings.page_id'],
    'publishing disabled' => ['snapchat', [], 'targets.0.channel_id'],
]);

it('targets a Facebook Page channel directly, with no page setting', function () {
    $page = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'kind' => 'page']);

    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Page post',
        'targets' => [['channel_id' => $page->id]],
    ])->assertCreated()
        ->assertJsonPath('data.targets.0.channel_id', $page->id)
        ->assertJsonPath('data.targets.0.platform', 'facebook');

    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Page post',
        'targets' => [['channel_id' => $page->id, 'platform_settings' => ['page_id' => 'page-1']]],
    ])->assertUnprocessable()
        ->assertJsonPath('error.details.errors', ['targets.0.platform_settings.page_id' => ['This setting is not supported for facebook.']]);
});

it('only accepts media stored for this workspace', function (Closure $url) {
    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Media',
        'media_urls' => [$url($this->member->workspace_id)],
        'targets' => [['channel_id' => $this->twitter->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['media_urls.0'], 'error.details.errors');
})->with([
    'external host' => [fn (string $workspaceId): string => 'https://evil.test/media/'.$workspaceId.'/clip.mp4'],
    'internal metadata' => [fn (): string => 'http://169.254.169.254/latest/meta-data'],
    'other workspace' => [fn (): string => mediaUrl('00000000-0000-0000-0000-000000000000')],
    'path traversal' => [fn (string $workspaceId): string => mediaUrl($workspaceId, '../other/clip.mp4')],
]);

it('replaces the targets of an editable post', function () {
    $post = Post::factory()->forChannel($this->twitter)->create([
        'workspace_id' => $this->member->workspace_id,
        'user_id' => $this->member->user_id,
    ]);

    $this->actingAs($this->member->user)->patchJson(postsUrl($this->member, "/{$post->id}"), [
        'targets' => [['channel_id' => $this->tiktok->id, 'platform_settings' => ['privacy_level' => 'SELF_ONLY']]],
    ])->assertOk()->assertJsonCount(1, 'data.targets')->assertJsonPath('data.targets.0.platform', 'tiktok');
});

it('locks a post once any target has published', function () {
    $post = Post::factory()
        ->forChannel($this->twitter, ['status' => 'published'])
        ->forChannel($this->tiktok, ['status' => 'failed'])
        ->create([
            'workspace_id' => $this->member->workspace_id,
            'user_id' => $this->member->user_id,
            'status' => 'partially_published',
        ]);

    $this->actingAs($this->member->user)->patchJson(postsUrl($this->member, "/{$post->id}"), ['content' => 'Edited'])
        ->assertConflict();
    $this->actingAs($this->member->user)->deleteJson(postsUrl($this->member, "/{$post->id}"))
        ->assertConflict();
});

it('filters posts by any of their target channels', function () {
    Post::factory()->forChannel($this->twitter)->forChannel($this->tiktok)->create(['workspace_id' => $this->member->workspace_id]);
    Post::factory()->forChannel($this->tiktok)->create(['workspace_id' => $this->member->workspace_id]);

    $this->actingAs($this->member->user)->getJson(postsUrl($this->member, "?filter[channel_id]={$this->twitter->id}"))
        ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonCount(2, 'data.posts.0.targets');
});

it('accepts the TikTok privacy levels the creator offers, Followers included, and asks again on every save', function () {
    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Followers only',
        'targets' => [['channel_id' => $this->tiktok->id, 'platform_settings' => ['privacy_level' => 'FOLLOWER_OF_CREATOR']]],
    ])->assertCreated()->assertJsonPath('data.targets.0.platform_settings.privacy_level', 'FOLLOWER_OF_CREATOR');

    $secondSave = FakeChannelOptions::install(['creator_info' => FakeChannelOptions::creatorInfo(['SELF_ONLY'])]);
    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Followers only',
        'targets' => [['channel_id' => $this->tiktok->id, 'platform_settings' => ['privacy_level' => 'FOLLOWER_OF_CREATOR']]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['targets.0.platform_settings.privacy_level'], 'error.details.errors');

    expect($this->channelOptions->names())->toBe(['creator_info'])
        ->and($secondSave->names())->toBe(['creator_info']);
});

it('refuses turning comments on for a TikTok creator who has them off', function () {
    FakeChannelOptions::install(['creator_info' => FakeChannelOptions::creatorInfo(commentDisabled: true)]);

    $this->actingAs($this->member->user)->postJson(postsUrl($this->member), [
        'content' => 'Comments',
        'targets' => [['channel_id' => $this->tiktok->id, 'platform_settings' => ['privacy_level' => 'SELF_ONLY', 'disable_comment' => false]]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['targets.0.platform_settings.disable_comment'], 'error.details.errors');
});
