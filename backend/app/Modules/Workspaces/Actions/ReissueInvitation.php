<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Billing\Exceptions\EmailVerificationRequired;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\WorkspaceInvitationNotification;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Throwable;

class ReissueInvitation
{
    /** @return array{invitation: WorkspaceInvitation, token: string} */
    public function execute(User $actor, WorkspaceInvitation $invitation): array
    {
        $result = DB::transaction(function () use ($actor, $invitation): array {
            $workspace = Workspace::whereKey($invitation->workspace_id)->lockForUpdate()->firstOrFail();
            $invitation = WorkspaceInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('invite', [$workspace, $invitation->role]);
            if (! $actor->hasVerifiedEmail()) {
                throw new EmailVerificationRequired('Verify your email address before inviting people.');
            }
            abort_unless(in_array($invitation->status, ['pending', 'expired'], true) && $invitation->accepted_at === null, 409);
            abort_if($workspace->hasMemberOrPendingInvitation($invitation->email, $invitation->id), 409);
            $token = bin2hex(random_bytes(32));
            $invitation->update([
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
                'status' => 'pending',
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
