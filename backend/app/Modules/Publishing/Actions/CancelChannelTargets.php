<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stops scheduled posts from going to channels that are being removed.
 *
 * It deletes the pending targets on those channels whose post is still
 * scheduled, locking the posts FOR UPDATE in id order first, so a post the
 * scheduler has already claimed is left alone. A scheduled post left with
 * no targets goes back to draft and loses its scheduled time. Drafts and
 * posts that are publishing or finished keep their targets. Returns the
 * number of posts it changed. Runs inside the caller's transaction when
 * there is one.
 */
class CancelChannelTargets
{
    /** @param list<string> $channelIds */
    public function execute(Workspace $workspace, array $channelIds): int
    {
        if ($channelIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($workspace, $channelIds): int {
            $posts = $this->lockScheduledPosts($workspace, $channelIds);

            if ($posts->isEmpty()) {
                return 0;
            }

            PublishingTarget::query()
                ->where('workspace_id', $workspace->id)
                ->whereIn('post_id', $posts->modelKeys())
                ->whereIn('channel_id', $channelIds)
                ->where('status', PublishingTargetStatus::Pending)
                ->delete();

            Post::query()
                ->whereKey($posts->modelKeys())
                ->whereDoesntHave('targets')
                ->get()
                ->each(function (Post $post): void {
                    $post->markAsDraft();
                    $post->save();
                });

            return $posts->count();
        });
    }

    /**
     * The scheduled posts with a pending target on one of the channels, locked in id order.
     *
     * @param  list<string>  $channelIds
     * @return Collection<int, Post>
     */
    private function lockScheduledPosts(Workspace $workspace, array $channelIds): Collection
    {
        $postIds = PublishingTarget::query()
            ->where('workspace_id', $workspace->id)
            ->whereIn('channel_id', $channelIds)
            ->where('status', PublishingTargetStatus::Pending)
            ->distinct()
            ->pluck('post_id');

        return Post::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($postIds->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (Post $post): bool => $post->status === PostStatus::Scheduled)
            ->values();
    }
}
