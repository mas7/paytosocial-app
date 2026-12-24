<?php

namespace App\Modules\Webhooks\Models;

use App\Modules\Webhooks\Enums\WebhookDeliveryStatus;
use App\Modules\Webhooks\Enums\WebhookEventType;
use Database\Factories\WebhookDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One event sent to one endpoint, with the exact signed body and its latest attempt. */
#[Fillable(['webhook_id', 'event_id', 'event_type', 'payload', 'status', 'attempts', 'next_attempt_at'])]
class WebhookDelivery extends Model
{
    /** @use HasFactory<WebhookDeliveryFactory> */
    use HasFactory, HasUuids, Prunable;

    protected static function newFactory(): WebhookDeliveryFactory
    {
        return WebhookDeliveryFactory::new();
    }

    /** @return array{event_type: WebhookEventType::class, status: WebhookDeliveryStatus::class, attempts: 'integer', last_response_status: 'integer', next_attempt_at: 'immutable_datetime', delivered_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'event_type' => WebhookEventType::class,
            'status' => WebhookDeliveryStatus::class,
            'attempts' => 'integer',
            'last_response_status' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Webhook, $this> */
    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }

    /** Deliveries are kept for 30 days. @return Builder<WebhookDelivery> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(30));
    }

    /** Pending and scheduled for now or earlier; claiming an attempt clears next_attempt_at. */
    public function isDue(): bool
    {
        return $this->status === WebhookDeliveryStatus::Pending
            && $this->next_attempt_at !== null
            && $this->next_attempt_at->lte(now());
    }
}
