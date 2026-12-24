<?php

namespace App\Modules\Analytics\Queries;

use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class PostAnalytics
{
    /** @return array<string, mixed> */
    public function execute(Workspace $workspace, string $postId): array
    {
        $post = Post::query()
            ->where('workspace_id', $workspace->id)
            ->with('targets')
            ->whereKey($postId)
            ->first();

        if (! $post instanceof Post) {
            throw (new ModelNotFoundException)->setModel(Post::class, [$postId]);
        }

        $start = $post->scheduled_for ?? $post->created_at;
        $publishedAt = $post->published_at;

        return [
            'post_id' => $post->id,
            'status' => $post->status->value,
            'published_at' => $publishedAt?->toIso8601String(),
            'targets' => $post->targets->map(fn (PublishingTarget $target): array => [
                'platform' => $target->platform->value,
                'status' => $target->status->value,
                'external_post_id' => $target->external_post_id,
                'external_url' => $target->external_url,
                'published_at' => $target->published_at?->toIso8601String(),
            ])->values()->all(),
            'metrics' => [
                'views' => null,
                'likes' => null,
                'comments' => null,
                'shares' => null,
                'clicks' => null,
                'engagement_rate' => null,
                'last_updated' => null,
            ],
            'performance' => [
                'time_to_publish' => $start !== null && $publishedAt !== null
                    ? $publishedAt->getTimestamp() - $start->getTimestamp()
                    : null,
                'publishing_attempts' => $post->targets->sum('attempts'),
            ],
        ];
    }
}
