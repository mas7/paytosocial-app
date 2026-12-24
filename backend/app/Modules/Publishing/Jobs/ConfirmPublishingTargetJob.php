<?php

namespace App\Modules\Publishing\Jobs;

use App\Modules\Publishing\Actions\ReconcilePublishingTarget;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Asks the platform whether a processing target went live, then checks again
 * after the next delay while it is still processing. After the last check
 * the target goes to a person to resolve.
 */
class ConfirmPublishingTargetJob implements ShouldQueue
{
    use Queueable;

    /** Minutes before each check, as in the legacy TikTok poller: about 16 hours in total. */
    public const CHECK_DELAYS_MINUTES = [1, 2, 5, 10, 20, 30, 60, 120, 240, 480];

    public int $tries = 1;

    public function __construct(
        public readonly string $targetId,
        public readonly int $check = 0,
    ) {
        $this->onQueue('publishing');
    }

    public static function schedule(string $targetId, int $check = 0): void
    {
        self::dispatch($targetId, $check)->delay(now()->addMinutes(self::CHECK_DELAYS_MINUTES[$check]));
    }

    public function handle(ReconcilePublishingTarget $reconcile): void
    {
        $isLastCheck = $this->check >= count(self::CHECK_DELAYS_MINUTES) - 1;

        $status = $reconcile->execute($this->targetId, $isLastCheck);

        if ($status === PublishingTargetStatus::Processing && ! $isLastCheck) {
            self::schedule($this->targetId, $this->check + 1);
        }
    }
}
