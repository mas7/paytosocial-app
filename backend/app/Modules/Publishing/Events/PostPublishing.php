<?php

namespace App\Modules\Publishing\Events;

use App\Modules\Publishing\Models\PublishingTarget;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A publishing target was claimed and its provider call is about to start. */
final class PostPublishing implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly string $postId;

    public readonly string $targetId;

    public readonly string $workspaceId;

    public readonly string $platform;

    public readonly string $status;

    public function __construct(PublishingTarget $target)
    {
        $this->postId = $target->post_id;
        $this->targetId = $target->id;
        $this->workspaceId = $target->workspace_id;
        $this->platform = $target->platform->value;
        $this->status = $target->status->value;
    }
}
