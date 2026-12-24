<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CancelInvitation
{
    public function execute(User $actor, WorkspaceInvitation $invitation): void
    {
        DB::transaction(function () use ($actor, $invitation): void {
            $workspace = Workspace::whereKey($invitation->workspace_id)->lockForUpdate()->firstOrFail();
            $invitation = WorkspaceInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('invite', [$workspace, $invitation->role]);
            abort_if($invitation->status === 'accepted' || $invitation->accepted_at !== null, 409);
            $invitation->update(['status' => 'cancelled']);
        });
    }
}
