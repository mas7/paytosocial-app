<?php

namespace App\Modules\Workspaces\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    public function can(WorkspacePermission $permission): bool
    {
        return match ($this) {
            self::Owner => true,
            self::Admin => ! in_array($permission, [
                WorkspacePermission::ManageBilling,
                WorkspacePermission::DeleteWorkspace,
                WorkspacePermission::TransferOwnership,
            ], true),
            self::Member => in_array($permission, [
                WorkspacePermission::CreatePost,
                WorkspacePermission::EditPost,
                WorkspacePermission::DeletePost,
                WorkspacePermission::ConnectAccount,
            ], true),
            self::Viewer => false,
        };
    }
}
