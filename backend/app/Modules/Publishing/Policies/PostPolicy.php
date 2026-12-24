<?php

namespace App\Modules\Publishing\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Gate;

class PostPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return Gate::forUser($user)->allows('view', $workspace);
    }

    public function view(User $user, Post $post): bool
    {
        return Gate::forUser($user)->allows('view', $post->workspace);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::CreatePost]);
    }

    public function update(User $user, Post $post): bool
    {
        return Gate::forUser($user)->allows('permission', [$post->workspace, WorkspacePermission::EditPost]);
    }

    public function delete(User $user, Post $post): bool
    {
        return Gate::forUser($user)->allows('permission', [$post->workspace, WorkspacePermission::DeletePost]);
    }
}
