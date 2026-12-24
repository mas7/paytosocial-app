<?php

namespace App\Modules\Assistant\Actions;

use App\Exceptions\DomainException;
use App\Modules\Assistant\Enums\ProposalStatus;
use App\Modules\Assistant\Models\AssistantPostProposal;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;

/** Discards the user's own pending proposal. */
class DiscardPostProposal
{
    public function execute(User $actor, Workspace $workspace, string $proposalId): AssistantPostProposal
    {
        $proposal = AssistantPostProposal::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $actor->id)
            ->whereKey($proposalId)
            ->firstOrFail();

        if ($proposal->status !== ProposalStatus::Pending) {
            throw new DomainException('This draft is no longer waiting for confirmation.', 'conflict_error', 'PROPOSAL_NOT_PENDING');
        }

        $proposal->update(['status' => ProposalStatus::Discarded]);

        return $proposal;
    }
}
