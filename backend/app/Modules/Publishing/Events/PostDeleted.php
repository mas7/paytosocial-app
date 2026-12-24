<?php

namespace App\Modules\Publishing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A post was deleted. */
final class PostDeleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $postId,
        public readonly string $workspaceId,
    ) {}
}
