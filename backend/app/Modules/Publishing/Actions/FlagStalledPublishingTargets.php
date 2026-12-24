<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Publishing\Enums\PublishingTargetActivityType;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Jobs\ConfirmPublishingTargetJob;
use App\Modules\Publishing\Jobs\PublishTargetJob;
use App\Modules\Publishing\Models\PublishingTarget;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Hands targets that stopped moving to a person.
 *
 * A target still "publishing" after its job's timeout lost its worker
 * mid-call; one still "processing" after the last confirmation check was
 * never confirmed. Either may be live, so both become
 * reconciliation_required instead of being retried. Returns the number of
 * targets flagged.
 */
class FlagStalledPublishingTargets
{
    private const MARGIN_MINUTES = 15;

    public function __construct(private SavePublishingOutcome $saveOutcome) {}

    public function execute(): int
    {
        $stalled = $this->flag(
            PublishingTargetStatus::Publishing,
            now()->subSeconds(PublishTargetJob::TIMEOUT_SECONDS)->subMinutes(self::MARGIN_MINUTES)->toImmutable(),
            fn (PublishingTarget $target) => $target->markOutcomeUnknown('PUBLISH_STALLED', 'Publishing stopped before the platform answered. Check the account, then resolve it.'),
        );

        $unconfirmed = $this->flag(
            PublishingTargetStatus::Processing,
            now()->subMinutes(array_sum(ConfirmPublishingTargetJob::CHECK_DELAYS_MINUTES))->subHours(2)->toImmutable(),
            fn (PublishingTarget $target) => $target->markUnconfirmed(),
        );

        return $stalled + $unconfirmed;
    }

    /** @param Closure(PublishingTarget): void $markUnknown */
    private function flag(PublishingTargetStatus $status, CarbonImmutable $inactiveSince, Closure $markUnknown): int
    {
        $targetIds = PublishingTarget::query()
            ->where('status', $status)
            ->where('last_activity_at', '<', $inactiveSince)
            ->pluck('id');

        return $targetIds
            ->filter(fn (string $targetId): bool => $this->saveOutcome->execute(
                $targetId,
                [$status],
                $markUnknown,
                PublishingTargetActivityType::ReconciliationRequired,
            ) !== null)
            ->count();
    }
}
