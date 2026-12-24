<?php

namespace App\Modules\Publishing\Http\Resources;

use App\Modules\Publishing\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Post */
class PostResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'workspace_id' => $this->workspace_id,
            'content' => $this->content,
            'media_urls' => $this->media_urls ?? [],
            'status' => $this->status->value,
            'scheduled_for' => $this->scheduled_for?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'targets' => PublishingTargetResource::collection($this->whenLoaded('targets')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
