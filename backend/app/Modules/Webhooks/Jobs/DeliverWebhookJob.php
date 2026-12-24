<?php

namespace App\Modules\Webhooks\Jobs;

use App\Modules\Webhooks\Actions\AttemptWebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Makes one delivery attempt. Retries are scheduled by the attempt itself, so the job runs once. */
class DeliverWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly string $deliveryId)
    {
        $this->onQueue('webhooks');
    }

    public function handle(AttemptWebhookDelivery $attempt): void
    {
        $attempt->execute($this->deliveryId);
    }
}
