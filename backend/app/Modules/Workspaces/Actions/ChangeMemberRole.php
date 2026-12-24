<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChangeMemberRole
{
    public function execute(User $actor, WorkspaceMember $member, WorkspaceRole $role): void
    {
        DB::transaction(function () use ($actor, $member, $role): void {
            Workspace::whereKey($member->workspace_id)->lockForUpdate()->firstOrFail();
            $member = WorkspaceMember::whereKey($member->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('changeRole', [$member, $role]);
            $member->update(['role' => $role]);
        });
    }
}
