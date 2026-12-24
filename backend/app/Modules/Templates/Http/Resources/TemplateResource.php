<?php

namespace App\Modules\Templates\Http\Resources;

use App\Modules\Templates\Models\PostTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PostTemplate */
class TemplateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'created_by' => $this->created_by,
            'name' => $this->name,
            'description' => $this->description,
            'content' => $this->content,
            'media_placeholders' => $this->media_placeholders,
            'category' => $this->category,
            'platforms' => $this->platforms,
            'tags' => $this->tags,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
