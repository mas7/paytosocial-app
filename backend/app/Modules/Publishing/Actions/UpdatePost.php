<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Media\Queries\WorkspaceMediaLocation;
use App\Modules\Publishing\Events\PostScheduled;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits a post that has not started publishing: content, media (stored for
 * this workspace), schedule, and its target channels, whose settings are
 * checked against the channels' options before the transaction opens.
 */
class UpdatePost
{
    public function __construct(
        private ReplacePostTargets $replaceTargets,
        private WorkspaceMediaLocation $mediaLocation,
    ) {}

    /** @param array{content?: string, targets?: list<array{channel_id: string, platform_settings?: array<string, mixed>}>, media_urls?: list<string>, scheduled_for?: \DateTimeInterface|null} $attributes */
    public function execute(Workspace $workspace, string $postId, array $attributes): Post
    {
        $this->ensureWorkspaceMedia($workspace, $attributes['media_urls'] ?? []);

        if (array_key_exists('targets', $attributes)) {
            $this->ensureEditable($workspace, $postId);
            $this->replaceTargets->check($workspace, $attributes['targets']);
        }

        return DB::transaction(function () use ($workspace, $postId, $attributes): Post {
            $post = Post::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($postId)
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('content', $attributes)) {
                $post->updateContent($attributes['content']);
            }

            if (array_key_exists('media_urls', $attributes)) {
                $post->updateMediaUrls($attributes['media_urls']);
            }

            if (array_key_exists('scheduled_for', $attributes)) {
                $post->updateSchedule($attributes['scheduled_for']);
            }

            if (array_key_exists('targets', $attributes)) {
                $post->ensureMutable();

                $this->replaceTargets->execute($post, $attributes['targets']);
            }

            $post->save();

            if ($post->wasJustScheduled()) {
                PostScheduled::dispatch($post);
            }

            return $post->fresh(['targets']);
        });
    }

    /** Refuses a missing or locked post before its new targets are checked with the providers; the transaction checks again under the lock. */
    private function ensureEditable(Workspace $workspace, string $postId): void
    {
        Post::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($postId)
            ->firstOrFail()
            ->ensureMutable();
    }

    /** @param list<string> $mediaUrls */
    private function ensureWorkspaceMedia(Workspace $workspace, array $mediaUrls): void
    {
        foreach ($mediaUrls as $index => $url) {
            if (! $this->mediaLocation->contains($workspace->id, $url)) {
                throw ValidationException::withMessages(["media_urls.{$index}" => ['Upload media to this workspace before using it in a post.']]);
            }
        }
    }
}
