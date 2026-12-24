<?php

namespace App\Modules\Workspaces\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $workspace->members()->where('user_id', $user->id)->exists();
    }

    public function permission(User $user, Workspace $workspace, WorkspacePermission $permission): bool
    {
        return $workspace->members()->where('user_id', $user->id)->first()?->role->can($permission) ?? false;
    }

    public function invite(User $user, Workspace $workspace, WorkspaceRole $role): bool
    {
        $actor = $workspace->members()->where('user_id', $user->id)->first();

        return $role !== WorkspaceRole::Owner
            && ($actor?->role->can(WorkspacePermission::InviteMember) ?? false)
            && ($role !== WorkspaceRole::Admin || $actor->role === WorkspaceRole::Owner);
    }
}
