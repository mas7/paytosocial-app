<?php

namespace App\Modules\Workspaces\Http\Resources;

use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Workspace */
class TeamOverviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'members' => WorkspaceMemberResource::collection($this->whenLoaded('members')),
            'invitations' => WorkspaceInvitationResource::collection($this->whenLoaded('invitations')),
        ];
    }
}
