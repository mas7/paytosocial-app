<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AcceptInvitation
{
    public function execute(User $user, string $token): Workspace
    {
        return DB::transaction(function () use ($user, $token): Workspace {
            $invitation = WorkspaceInvitation::where('token_hash', hash('sha256', $token))->firstOrFail();
            // Lock FK users before workspace/invitation rows, matching account deletion.
            $users = User::whereIn('id', array_filter([$user->id, $invitation->invited_by]))
                ->orderBy('id')->lockForUpdate()->get();
            $user = $users->firstWhere('id', $user->id);
            abort_unless($user !== null, 404);
            $workspace = Workspace::whereKey($invitation->workspace_id)->lockForUpdate()->firstOrFail();
            $invitation = WorkspaceInvitation::where('token_hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
            abort_if($invitation->status !== 'pending' || $invitation->accepted_at !== null || $invitation->expires_at->lte(now())
                || Str::lower(trim($invitation->email)) !== Str::lower(trim($user->email)), 404);

            abort_if($workspace->members()->where('user_id', $user->id)->exists(), 409);
            $workspace->members()->create([
                'user_id' => $user->id,
                'role' => $invitation->role,
                'invited_by' => $invitation->invited_by,
                'joined_at' => now(),
            ]);
            $invitation->update(['status' => 'accepted', 'accepted_at' => now()]);
            $workspace->invitations()->whereRaw('lower(email) = ?', [Str::lower(trim($user->email))])
                ->where('status', 'pending')->where('id', '!=', $invitation->id)->update(['status' => 'cancelled']);

            return $workspace;
        });
    }
}
