<?php

namespace App\Modules\Workspaces\Queries;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Collection;

/** The owner and admins of a workspace: the people who manage its accounts and integrations. */
class WorkspaceManagers
{
    /** @return Collection<int, User> */
    public function execute(string $workspaceId): Collection
    {
        return User::query()
            ->whereIn('id', WorkspaceMember::query()
                ->where('workspace_id', $workspaceId)
                ->whereIn('role', [WorkspaceRole::Owner, WorkspaceRole::Admin])
                ->select('user_id'))
            ->get();
    }
}
