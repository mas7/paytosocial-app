<?php

namespace App\Modules\Workspaces\Queries;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * What the invite page shows before someone accepts: the workspace, who
 * invited them, the role, and the team's size and platforms. The raw token
 * is the only key; unknown tokens are not found, and a pending invitation
 * past its deadline reads as expired.
 */
class InvitationPreview
{
    /** @return array{email: string, role: string, status: string, expires_at: string, workspace_name: string, inviter_name: string, member_count: int, connected_platforms: list<string>} */
    public function execute(string $token): array
    {
        $invitation = WorkspaceInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->with('workspace')
            ->first() ?? throw new ModelNotFoundException;

        $inviter = User::query()->find($invitation->invited_by);

        return [
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'status' => $invitation->status === 'pending' && $invitation->expires_at->isPast() ? 'expired' : $invitation->status,
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'workspace_name' => $invitation->workspace->name,
            'inviter_name' => $inviter?->name ?: ($inviter->email ?? 'A workspace admin'),
            'member_count' => WorkspaceMember::query()->where('workspace_id', $invitation->workspace_id)->count(),
            'connected_platforms' => Channel::query()
                ->where('workspace_id', $invitation->workspace_id)
                ->distinct()
                ->orderBy('platform')
                ->pluck('platform')
                ->map(fn ($platform): string => $platform->value)
                ->values()
                ->all(),
        ];
    }
}
