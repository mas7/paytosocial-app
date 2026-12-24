<?php

namespace App\Modules\Publishing\Events;

use App\Modules\Publishing\Models\Post;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A post was scheduled, or its scheduled time changed. */
final class PostScheduled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly string $postId;

    public readonly string $workspaceId;

    public readonly string $status;

    public readonly ?string $scheduledFor;

    public function __construct(Post $post)
    {
        $this->postId = $post->id;
        $this->workspaceId = $post->workspace_id;
        $this->status = $post->status->value;
        $this->scheduledFor = $post->scheduled_for?->toIso8601String();
    }
}
