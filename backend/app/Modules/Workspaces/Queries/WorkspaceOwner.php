<?php

namespace App\Modules\Workspaces\Queries;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;

class WorkspaceOwner
{
    public function execute(Workspace $workspace): ?User
    {
        $ownerIds = WorkspaceMember::query()
            ->select('user_id')
            ->where('workspace_id', $workspace->id)
            ->where('role', WorkspaceRole::Owner);

        return User::query()
            ->whereIn('id', $ownerIds)
            ->first();
    }
}
