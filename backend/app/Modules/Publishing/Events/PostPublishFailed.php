<?php

namespace App\Modules\Publishing\Events;

use App\Modules\Publishing\Models\PublishingTarget;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A publishing target failed, or its outcome is unknown and needs a person to resolve it. */
final class PostPublishFailed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly string $postId;

    public readonly string $targetId;

    public readonly string $workspaceId;

    public readonly string $platform;

    public readonly string $status;

    /** Why the target failed, such as CHANNEL_NEEDS_RECONNECT; null when no code was recorded. */
    public readonly ?string $errorCode;

    public function __construct(PublishingTarget $target)
    {
        $this->postId = $target->post_id;
        $this->targetId = $target->id;
        $this->workspaceId = $target->workspace_id;
        $this->platform = $target->platform->value;
        $this->status = $target->status->value;
        $this->errorCode = $target->error_code;
    }
}
