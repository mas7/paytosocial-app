<?php

namespace App\Modules\Publishing\Http\Resources;

use App\Modules\Publishing\Models\PublishingTarget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PublishingTarget */
class PublishingTargetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'channel_id' => $this->channel_id,
            'platform' => $this->platform->value,
            'status' => $this->status->value,
            'platform_settings' => (object) $this->platform_settings,
            'external_post_id' => $this->external_post_id,
            'external_url' => $this->external_url,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'attempts' => $this->attempts,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
