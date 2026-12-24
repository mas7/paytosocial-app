<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Media\Queries\WorkspaceMediaLocation;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Events\PostCreated;
use App\Modules\Publishing\Events\PostScheduled;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a draft, or a scheduled post when a time is given, for one or more
 * channels. Each channel becomes a pending publishing target, and media must
 * already be stored for this workspace. Target settings are checked against
 * the channels' options before the transaction opens.
 */
class CreatePost
{
    public function __construct(
        private ReplacePostTargets $replaceTargets,
        private WorkspaceMediaLocation $mediaLocation,
    ) {}

    /** @param array{content: string, targets: list<array{channel_id: string, platform_settings?: array<string, mixed>}>, media_urls?: list<string>, scheduled_for?: \DateTimeInterface|null} $attributes */
    public function execute(User $actor, Workspace $workspace, array $attributes): Post
    {
        $this->ensureWorkspaceMedia($workspace, $attributes['media_urls'] ?? []);
        $this->replaceTargets->check($workspace, $attributes['targets']);

        return DB::transaction(function () use ($actor, $workspace, $attributes): Post {
            $post = new Post([
                'user_id' => $actor->id,
                'workspace_id' => $workspace->id,
                'content' => $attributes['content'],
                'media_urls' => $attributes['media_urls'] ?? [],
                'status' => 'draft',
            ]);

            $post->save();

            $this->replaceTargets->execute($post, $attributes['targets']);

            if (($attributes['scheduled_for'] ?? null) !== null) {
                $post->schedule($attributes['scheduled_for']);

                $post->save();
            }

            PostCreated::dispatch($post);

            if ($post->status === PostStatus::Scheduled) {
                PostScheduled::dispatch($post);
            }

            return $post->fresh(['targets']);
        });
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
