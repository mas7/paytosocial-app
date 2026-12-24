<?php

namespace App\Modules\Workspaces\Queries;

use App\Modules\Workspaces\Models\Workspace;

class TeamOverview
{
    public function execute(Workspace $workspace): Workspace
    {
        return $workspace->load([
            'members' => fn ($query) => $query->join('users', 'users.id', '=', 'workspace_members.user_id')
                ->select(['workspace_members.id', 'workspace_members.workspace_id', 'workspace_members.user_id', 'workspace_members.role',
                    'workspace_members.joined_at', 'workspace_members.invited_by', 'users.name', 'users.email', 'users.image'])
                ->orderBy('workspace_members.id'),
            'invitations' => fn ($query) => $query->where('status', 'pending')->orderBy('id'),
        ]);
    }
}
