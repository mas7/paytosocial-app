<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteWorkspace
{
    public function execute(User $actor, Workspace $workspace): void
    {
        DB::transaction(function () use ($actor, $workspace): void {
            $workspace = Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('permission', [$workspace, WorkspacePermission::DeleteWorkspace]);
            $workspace->delete();
        });
    }
}
