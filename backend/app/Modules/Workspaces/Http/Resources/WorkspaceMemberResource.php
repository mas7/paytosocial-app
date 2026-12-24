<?php

namespace App\Modules\Workspaces\Http\Resources;

use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkspaceMember */
class WorkspaceMemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'role' => $this->role->value,
            'name' => $this->getAttribute('name'),
            'email' => $this->getAttribute('email'),
            'image' => $this->getAttribute('image'),
            'joined_at' => $this->joined_at->toIso8601String(),
            'invited_by' => $this->invited_by,
        ];
    }
}
