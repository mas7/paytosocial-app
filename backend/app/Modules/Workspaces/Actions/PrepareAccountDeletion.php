<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;

/**
 * Removes the user from every workspace before their account is deleted. Workspaces they own are
 * deleted with everything in them, including other members' access; other memberships are removed.
 */
class PrepareAccountDeletion
{
    public function __construct(private DeleteWorkspace $deleteWorkspace) {}

    public function execute(User $user): void
    {
        DB::transaction(function () use ($user): void {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            Workspace::whereHas('members', fn ($query) => $query->where('user_id', $user->id)->orWhere('invited_by', $user->id))
                ->orWhereHas('invitations', fn ($query) => $query->where('invited_by', $user->id))
                ->orderBy('id')->lockForUpdate()->get(['id']);
            $memberships = WorkspaceMember::where('user_id', $user->id)->orderBy('id')->lockForUpdate()->get();

            $memberships->where('role', WorkspaceRole::Owner)
                ->each(fn (WorkspaceMember $membership) => $this->deleteWorkspace->execute($user, Workspace::findOrFail($membership->workspace_id)));

            WorkspaceMember::where('user_id', $user->id)->delete();
        });
    }
}
