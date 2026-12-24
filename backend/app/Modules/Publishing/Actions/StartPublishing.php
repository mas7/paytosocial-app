<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Jobs\PublishTargetJob;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use Illuminate\Support\Facades\Context;

/**
 * Starts delivering a post the caller has locked inside its transaction.
 *
 * It locks the post's targets, moves failed targets back to pending, makes
 * the post status a summary of its targets, and queues one PublishTargetJob
 * per pending target after commit. Published targets and targets with an
 * unknown outcome are never sent again. Given target ids, only those targets
 * are retried and sent; the rest stay as they are.
 */
class StartPublishing
{
    /** @param list<string>|null $only */
    public function execute(Post $post, ?array $only = null): void
    {
        $targets = $post->targets()
            ->lockForUpdate()
            ->get();
        $chosen = fn (PublishingTarget $target): bool => $only === null || in_array($target->id, $only, true);

        $targets
            ->filter(fn (PublishingTarget $target): bool => $target->status === PublishingTargetStatus::Failed && $chosen($target))
            ->each(fn (PublishingTarget $target) => $target->queueRetry());
        $post->summarizeTargets($targets);

        $targets->each(fn (PublishingTarget $target) => $target->save());
        $post->save();

        $targets
            ->filter(fn (PublishingTarget $target): bool => $target->status === PublishingTargetStatus::Pending && $chosen($target))
            ->each(fn (PublishingTarget $target) => PublishTargetJob::dispatch($target->id, Context::get('request_id'))->afterCommit());
    }
}
