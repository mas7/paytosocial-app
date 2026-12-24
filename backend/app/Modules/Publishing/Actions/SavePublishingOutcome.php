<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Publishing\Enums\PublishingTargetActivityType;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Events\PostPublished;
use App\Modules\Publishing\Events\PostPublishFailed;
use App\Modules\Publishing\Events\PostPublishing;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Applies one state change to a publishing target in a short transaction.
 *
 * It locks the post and then the target (always in that order), skips the
 * change when the target has meanwhile left the expected statuses, appends
 * the activity, re-summarizes the post status from all its targets, and
 * dispatches the matching publishing event after commit. Returns null when
 * the change was skipped.
 */
class SavePublishingOutcome
{
    /**
     * @param  list<PublishingTargetStatus>  $expectedStatuses
     * @param  Closure(PublishingTarget): void  $change
     * @param  array<string, mixed>  $details
     */
    public function execute(
        string $targetId,
        array $expectedStatuses,
        Closure $change,
        PublishingTargetActivityType $activity,
        array $details = [],
        ?string $requestId = null,
    ): ?PublishingTarget {
        return DB::transaction(function () use ($targetId, $expectedStatuses, $change, $activity, $details, $requestId): ?PublishingTarget {
            $postId = PublishingTarget::query()
                ->whereKey($targetId)
                ->value('post_id');

            $post = Post::query()
                ->whereKey($postId)
                ->lockForUpdate()
                ->firstOrFail();

            $target = PublishingTarget::query()
                ->whereKey($targetId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($target->status, $expectedStatuses, true)) {
                return null;
            }

            $change($target);
            $target->last_activity_at = CarbonImmutable::now();

            $target->save();

            $target->activities()->create([
                'type' => $activity,
                'attempt' => $target->attempts,
                'request_id' => $requestId,
                'details' => $details,
            ]);

            $post->summarizeTargets($post->targets()->get());

            $post->save();

            $this->dispatchEvent($target, $activity);

            return $target;
        });
    }

    private function dispatchEvent(PublishingTarget $target, PublishingTargetActivityType $activity): void
    {
        if ($activity === PublishingTargetActivityType::Claimed) {
            PostPublishing::dispatch($target);

            return;
        }

        match ($target->status) {
            PublishingTargetStatus::Published => PostPublished::dispatch($target),
            PublishingTargetStatus::Failed, PublishingTargetStatus::ReconciliationRequired => PostPublishFailed::dispatch($target),
            default => null,
        };
    }
}
