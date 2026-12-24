<?php

namespace App\Modules\Publishing\Jobs;

use App\Modules\Publishing\Actions\PublishTarget;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Publishes one target. It runs once: a retried job could post twice, so an
 * unknown outcome goes to reconciliation instead of another attempt. The
 * timeout covers large video uploads and platform processing waits.
 */
class PublishTargetJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const TIMEOUT_SECONDS = 1800;

    public int $tries = 1;

    public int $timeout = self::TIMEOUT_SECONDS;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly string $targetId,
        public readonly ?string $requestId = null,
    ) {
        $this->onQueue('publishing');
    }

    public function uniqueId(): string
    {
        return $this->targetId;
    }

    public function handle(PublishTarget $publish): void
    {
        $publish->execute($this->targetId, $this->requestId);
    }
}
