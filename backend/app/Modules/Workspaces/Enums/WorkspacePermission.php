<?php

namespace App\Modules\Workspaces\Enums;

enum WorkspacePermission: string
{
    case CreatePost = 'create_post';
    case EditPost = 'edit_post';
    case DeletePost = 'delete_post';
    case ConnectAccount = 'connect_account';
    case InviteMember = 'invite_member';
    case RemoveMember = 'remove_member';
    case ChangeRole = 'change_role';
    case ManageBilling = 'manage_billing';
    case DeleteWorkspace = 'delete_workspace';
    case EditSettings = 'edit_settings';
    case TransferOwnership = 'transfer_ownership';
}
