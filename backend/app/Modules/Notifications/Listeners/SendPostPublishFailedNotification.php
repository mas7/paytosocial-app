<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\PostPublishFailedNotification;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Events\PostPublished;
use App\Modules\Publishing\Events\PostPublishFailed;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Queries\WorkspaceOwner;
use Illuminate\Support\Facades\Cache;

/**
 * Tells the post's author once a post has finished publishing without
 * reaching every channel. Each target fires its own event and the last one
 * to finish may have succeeded, so this listens to both outcomes, waits
 * until no target is in progress, and sends once per set of
 * attempts: a retry that fails again sends a new one, while a person
 * resolving an unknown outcome does not. Falls back to the workspace owner
 * when the author has left the workspace.
 */
class SendPostPublishFailedNotification
{
    public function __construct(private WorkspaceOwner $workspaceOwner) {}

    public function handle(PostPublishFailed|PostPublished $event): void
    {
        $post = Post::query()
            ->with('targets.channel')
            ->find($event->postId);

        if ($post === null || ! $this->finishedWithFailures($post) || ! Cache::add($this->onceKey($post), true, now()->addDays(30))) {
            return;
        }

        $this->recipient($post)?->notify(new PostPublishFailedNotification(
            $post->id,
            $post->workspace_id,
            $post->content,
            $post->targets
                ->reject(fn (PublishingTarget $target): bool => $target->status === PublishingTargetStatus::Published)
                ->map(fn (PublishingTarget $target): array => [
                    'platform' => $target->platform->value,
                    'account' => $target->channel->handle ?? $target->channel->name,
                    'status' => $target->status->value,
                    'reason' => $target->error_message,
                    'error_code' => $target->error_code,
                ])
                ->values()
                ->all(),
        ));
    }

    private function finishedWithFailures(Post $post): bool
    {
        return $post->status === PostStatus::Failed || $post->status === PostStatus::PartiallyPublished;
    }

    private function onceKey(Post $post): string
    {
        $attempts = $post->targets
            ->map(fn (PublishingTarget $target): string => "{$target->id}:{$target->attempts}")
            ->sort()
            ->implode(',');

        return "notifications:post-publish-failed:{$post->id}:".sha1($attempts);
    }

    private function recipient(Post $post): ?User
    {
        $authorIsMember = WorkspaceMember::query()
            ->where('workspace_id', $post->workspace_id)
            ->where('user_id', $post->user_id)
            ->exists();

        if ($authorIsMember) {
            return User::query()->find($post->user_id);
        }

        return $this->workspaceOwner->execute(Workspace::query()->findOrFail($post->workspace_id));
    }
}
