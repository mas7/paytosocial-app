<?php

namespace App\Modules\Templates\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;

class PostTemplatePolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $this->membership($user, $workspace) !== null;
    }

    public function view(User $user, PostTemplate $template): bool
    {
        return $this->membership($user, $template->workspace) !== null;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $this->membership($user, $workspace)?->role->can(WorkspacePermission::CreatePost) ?? false;
    }

    public function update(User $user, PostTemplate $template): bool
    {
        $membership = $this->membership($user, $template->workspace);

        return $template->created_by === $user->id
            && ($membership?->role->can(WorkspacePermission::EditPost) ?? false);
    }

    public function delete(User $user, PostTemplate $template): bool
    {
        $membership = $this->membership($user, $template->workspace);

        return in_array($membership?->role, [WorkspaceRole::Owner, WorkspaceRole::Admin], true)
            || ($template->created_by === $user->id
                && ($membership?->role->can(WorkspacePermission::DeletePost) ?? false));
    }

    public function useTemplate(User $user, PostTemplate $template): bool
    {
        return $this->membership($user, $template->workspace)?->role->can(WorkspacePermission::CreatePost) ?? false;
    }

    private function membership(User $user, Workspace $workspace): ?WorkspaceMember
    {
        return $workspace->members()->where('user_id', $user->id)->first();
    }
}
