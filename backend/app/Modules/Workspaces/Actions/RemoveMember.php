<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RemoveMember
{
    public function execute(User $actor, WorkspaceMember $member): void
    {
        DB::transaction(function () use ($actor, $member): void {
            Workspace::whereKey($member->workspace_id)->lockForUpdate()->firstOrFail();
            $member = WorkspaceMember::whereKey($member->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('delete', $member);
            $member->delete();
        });
    }
}
