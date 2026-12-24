<?php

namespace App\Modules\Webhooks\Actions;

use App\Exceptions\DomainException;
use App\Modules\Webhooks\Enums\WebhookDeliveryStatus;
use App\Modules\Webhooks\Jobs\DeliverWebhookJob;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Models\WebhookDelivery;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Sends a failed delivery again with a fresh set of retries. It keeps its
 * event ID and body, so receivers can recognise a duplicate. Only failed
 * deliveries of active endpoints can be sent again.
 */
class RedeliverWebhook
{
    public function execute(Workspace $workspace, string $webhookId, string $deliveryId): WebhookDelivery
    {
        return DB::transaction(function () use ($workspace, $webhookId, $deliveryId): WebhookDelivery {
            $webhook = Webhook::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($webhookId)
                ->firstOrFail();

            $delivery = $webhook->deliveries()
                ->whereKey($deliveryId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($delivery->status !== WebhookDeliveryStatus::Failed || ! $webhook->isActive()) {
                throw new DomainException('Only failed deliveries to an active endpoint can be sent again.', 'conflict_error', 'DELIVERY_NOT_REDELIVERABLE');
            }

            $delivery->forceFill([
                'status' => WebhookDeliveryStatus::Pending,
                'attempts' => 0,
                'last_response_status' => null,
                'last_error' => null,
                'next_attempt_at' => now(),
            ])->save();

            DeliverWebhookJob::dispatch($delivery->id)->afterCommit();

            return $delivery;
        });
    }
}
