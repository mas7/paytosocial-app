<?php

namespace App\Modules\Workspaces\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\WorkspaceMember;

class WorkspaceMemberPolicy
{
    public function changeRole(User $user, WorkspaceMember $member, WorkspaceRole $role): bool
    {
        $actor = WorkspaceMember::where('workspace_id', $member->workspace_id)->where('user_id', $user->id)->first();

        return $role !== WorkspaceRole::Owner
            && $member->role !== WorkspaceRole::Owner
            && ($actor?->role === WorkspaceRole::Owner
                || ($actor?->role === WorkspaceRole::Admin && $member->role !== WorkspaceRole::Admin && $role !== WorkspaceRole::Admin));
    }

    public function delete(User $user, WorkspaceMember $member): bool
    {
        $actor = WorkspaceMember::where('workspace_id', $member->workspace_id)->where('user_id', $user->id)->first();

        return $member->role !== WorkspaceRole::Owner
            && ($actor?->role === WorkspaceRole::Owner
                || ($actor?->role === WorkspaceRole::Admin && $member->role !== WorkspaceRole::Admin));
    }
}
