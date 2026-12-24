<?php

namespace App\Modules\Webhooks\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Webhooks\Enums\WebhookEventType;
use App\Modules\Webhooks\Enums\WebhookStatus;
use App\Modules\Webhooks\Jobs\DeliverWebhookJob;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Models\WebhookDelivery;
use Illuminate\Support\Str;

/**
 * Creates one delivery per active endpoint of the workspace that subscribes
 * to the event, and queues its first attempt. Every endpoint gets the same
 * event ID and the same JSON body ({type, timestamp, data}), which is stored
 * so retries send identical bytes. Nothing is sent while the workspace owner
 * has no access. Returns the number of deliveries.
 */
class QueueWebhookEvent
{
    public function __construct(private SubscriptionAccess $subscriptionAccess) {}

    /** @param array<string, mixed> $data */
    public function execute(WebhookEventType $type, string $workspaceId, array $data): int
    {
        $webhooks = Webhook::query()
            ->where('workspace_id', $workspaceId)
            ->where('status', WebhookStatus::Active)
            ->whereJsonContains('events', $type->value)
            ->get();

        if ($webhooks->isEmpty() || ! $this->subscriptionAccess->hasWorkspaceAccess($webhooks->first()->workspace)) {
            return 0;
        }

        $eventId = 'msg_'.Str::ulid();
        $payload = json_encode([
            'type' => $type->value,
            'timestamp' => now()->toIso8601ZuluString('microsecond'),
            'data' => ['workspace_id' => $workspaceId, ...$data],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $webhooks->each(function (Webhook $webhook) use ($eventId, $type, $payload): void {
            $delivery = WebhookDelivery::query()->create([
                'webhook_id' => $webhook->id,
                'event_id' => $eventId,
                'event_type' => $type,
                'payload' => $payload,
                'next_attempt_at' => now(),
            ]);

            DeliverWebhookJob::dispatch($delivery->id);
        });

        return $webhooks->count();
    }
}
