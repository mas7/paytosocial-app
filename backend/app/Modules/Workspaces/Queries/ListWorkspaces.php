<?php

namespace App\Modules\Workspaces\Queries;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

class ListWorkspaces
{
    /** @return Collection<int, Workspace> */
    public function execute(User $user): Collection
    {
        return Workspace::join('workspace_members', 'workspace_members.workspace_id', '=', 'workspaces.id')
            ->where('workspace_members.user_id', $user->id)
            ->select(['workspaces.*', 'workspace_members.role'])
            ->orderBy('workspaces.id')->get();
    }
}
