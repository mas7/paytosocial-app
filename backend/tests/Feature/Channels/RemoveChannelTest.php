<?php

use App\Modules\Publishing\Actions\CancelChannelTargets;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->channel = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter', 'handle' => 'bakery']);
    $this->other = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin']);
});

/** @param list<Channel> $channels */
function postTo(array $channels, string $status, array $target = []): Post
{
    $factory = Post::factory();
    foreach ($channels as $channel) {
        $factory = $factory->forChannel($channel, $target);
    }

    return $factory->create([
        'workspace_id' => $channels[0]->workspace_id,
        'status' => $status,
        'scheduled_for' => in_array($status, ['scheduled', 'publishing'], true) ? now()->addDay() : null,
    ]);
}

function removeChannelUrl(WorkspaceMember $member, Channel $channel): string
{
    return "/api/v1/workspaces/{$member->workspace_id}/channels/{$channel->id}";
}

it('cancels the channel\'s pending targets on scheduled posts and leaves every other post alone', function () {
    Event::fake([ChannelRemoved::class]);
    $sharedA = postTo([$this->channel, $this->other], 'scheduled');
    $sharedB = postTo([$this->channel, $this->other], 'scheduled');
    $single = postTo([$this->channel], 'scheduled');
    $draft = postTo([$this->channel], 'draft');
    $published = postTo([$this->channel], 'published', ['status' => 'published', 'published_at' => now()->subDay()]);
    $publishing = postTo([$this->channel], 'publishing', ['status' => 'publishing']);
    $otherOnly = postTo([$this->other], 'scheduled');

    $this->actingAs($this->member->user)->deleteJson(removeChannelUrl($this->member, $this->channel))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.cancelled_posts', 3);

    foreach ([$sharedA, $sharedB] as $shared) {
        $fresh = $shared->fresh();
        expect($fresh->status)->toBe(PostStatus::Scheduled)
            ->and($fresh->scheduled_for)->not->toBeNull()
            ->and($fresh->targets()->pluck('channel_id')->all())->toBe([$this->other->id]);
    }
    expect($single->fresh()->status)->toBe(PostStatus::Draft)
        ->and($single->fresh()->scheduled_for)->toBeNull()
        ->and($single->targets()->count())->toBe(0)
        ->and($draft->targets()->pluck('channel_id')->all())->toBe([$this->channel->id])
        ->and($published->targets()->pluck('channel_id')->all())->toBe([$this->channel->id])
        ->and($publishing->targets()->pluck('channel_id')->all())->toBe([$this->channel->id])
        ->and($publishing->fresh()->status)->toBe(PostStatus::Publishing)
        ->and($otherOnly->targets()->pluck('channel_id')->all())->toBe([$this->other->id])
        ->and(PublishingTarget::query()->where('channel_id', $this->other->id)->count())->toBe(3)
        ->and($this->channel->fresh()->trashed())->toBeTrue();
    Event::assertDispatchedTimes(ChannelRemoved::class, 1);
});

it('answers with no cancelled posts when nothing was scheduled', function () {
    postTo([$this->channel], 'draft');

    $this->actingAs($this->member->user)->deleteJson(removeChannelUrl($this->member, $this->channel))
        ->assertOk()
        ->assertJsonPath('message', 'Channel removed')
        ->assertJsonPath('data.cancelled_posts', 0);
});

it('leaves a scheduled target that is no longer pending', function () {
    $failed = postTo([$this->channel, $this->other], 'scheduled', ['status' => 'failed']);

    $this->actingAs($this->member->user)->deleteJson(removeChannelUrl($this->member, $this->channel))
        ->assertOk()
        ->assertJsonPath('data.cancelled_posts', 0);

    expect($failed->targets()->count())->toBe(2);
});

it('only cancels targets in the workspace it is given', function () {
    $foreign = Channel::factory()->create(['platform' => 'twitter']);
    $foreignPost = postTo([$foreign], 'scheduled');

    $cancelled = app(CancelChannelTargets::class)->execute($this->channel->workspace, [$foreign->id]);

    expect($cancelled)->toBe(0)
        ->and($foreignPost->targets()->count())->toBe(1)
        ->and($foreignPost->fresh()->status)->toBe(PostStatus::Scheduled);
});
