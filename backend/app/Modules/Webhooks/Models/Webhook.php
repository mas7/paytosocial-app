<?php

namespace App\Modules\Webhooks\Models;

use App\Modules\Webhooks\Enums\WebhookStatus;
use App\Modules\Workspaces\Models\Workspace;
use Database\Factories\WebhookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer endpoint that receives signed event deliveries. */
#[Fillable(['workspace_id', 'url', 'events', 'secret', 'status'])]
#[Hidden(['secret'])]
class Webhook extends Model
{
    /** @use HasFactory<WebhookFactory> */
    use HasFactory, HasUuids;

    /** Consecutive exhausted deliveries that mark the endpoint failed. */
    public const FAILURE_LIMIT = 10;

    protected static function newFactory(): WebhookFactory
    {
        return WebhookFactory::new();
    }

    /** @return array{events: 'array', secret: 'encrypted', status: WebhookStatus::class, failure_count: 'integer', last_failure_at: 'immutable_datetime', last_success_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'events' => 'array',
            'secret' => 'encrypted',
            'status' => WebhookStatus::class,
            'failure_count' => 'integer',
            'last_failure_at' => 'immutable_datetime',
            'last_success_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function isActive(): bool
    {
        return $this->status === WebhookStatus::Active;
    }
}
