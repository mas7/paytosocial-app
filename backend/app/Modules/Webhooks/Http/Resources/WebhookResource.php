<?php

namespace App\Modules\Webhooks\Http\Resources;

use App\Modules\Webhooks\Models\Webhook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Webhook */
class WebhookResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'url' => $this->url,
            'events' => $this->events,
            'status' => $this->status->value,
            'failure_count' => $this->failure_count,
            'last_failure_at' => $this->last_failure_at?->toIso8601String(),
            'last_success_at' => $this->last_success_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
