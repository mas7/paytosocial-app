<?php

namespace App\Modules\SocialAccounts\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;

/** Every member can see a workspace's channels and logins; connecting, adding, refreshing and removing need the connect-account permission. */
class ChannelPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->members()->where('user_id', $user->id)->exists();
    }

    public function connect(User $user, Workspace $workspace): bool
    {
        return $workspace->members()->where('user_id', $user->id)->first()?->role->can(WorkspacePermission::ConnectAccount) ?? false;
    }
}
