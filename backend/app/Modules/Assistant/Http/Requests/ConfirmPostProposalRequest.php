<?php

namespace App\Modules\Assistant\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Gate;

/** Confirming creates a post, so it needs the same permission as the composer. */
class ConfirmPostProposalRequest extends AssistantRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::CreatePost]);
    }
}
