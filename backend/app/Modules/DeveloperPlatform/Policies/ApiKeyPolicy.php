<?php

namespace App\Modules\DeveloperPlatform\Policies;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;

class ApiKeyPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $this->canManage($user, $workspace);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $this->canManage($user, $workspace);
    }

    public function revoke(User $user, WorkspaceApiKey $apiKey): bool
    {
        return $this->canManage($user, $apiKey->workspace);
    }

    private function canManage(User $user, Workspace $workspace): bool
    {
        return $workspace->members()->where('user_id', $user->id)
            ->whereIn('role', ['owner', 'admin'])->exists();
    }
}
