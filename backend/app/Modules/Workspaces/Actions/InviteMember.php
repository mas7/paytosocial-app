<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Billing\Exceptions\EmailVerificationRequired;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\WorkspaceInvitationNotification;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

class InviteMember
{
    /** @return array{invitation: WorkspaceInvitation, token: string} */
    public function execute(User $actor, Workspace $workspace, string $email, WorkspaceRole $role): array
    {
        $result = DB::transaction(function () use ($actor, $workspace, $email, $role): array {
            $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $workspace = Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('invite', [$workspace, $role]);
            if (! $actor->hasVerifiedEmail()) {
                throw new EmailVerificationRequired('Verify your email address before inviting people.');
            }
            $email = Str::lower(trim($email));
            abort_if($workspace->hasMemberOrPendingInvitation($email), 409);
            $token = bin2hex(random_bytes(32));
            $invitation = WorkspaceInvitation::create([
                'workspace_id' => $workspace->id,
                'invited_by' => $actor->id,
                'email' => $email,
                'role' => $role,
                'status' => 'pending',
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);

            return ['invitation' => $invitation, 'token' => $token];
        });

        $this->sendInvitationEmail($actor, $result['invitation'], $result['token']);

        return $result;
    }

    /**
     * The invitation stands even when the email cannot be queued; the
     * response still carries the token, so the link can be shared by hand.
     */
    private function sendInvitationEmail(User $actor, WorkspaceInvitation $invitation, string $token): void
    {
        try {
            Notification::route('mail', $invitation->email)->notify(new WorkspaceInvitationNotification(
                $invitation->workspace()->value('name'),
                $actor->name,
                $invitation->role->value,
                $token,
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
