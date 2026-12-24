<?php

namespace App\Modules\Assistant\Actions;

use App\Exceptions\DomainException;
use App\Modules\Assistant\Enums\ProposalStatus;
use App\Modules\Assistant\Models\AssistantPostProposal;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Actions\CreatePost;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Turns the user's own pending proposal into a post through CreatePost, so
 * the post gets exactly the validation and events of the composer. Other
 * users' proposals are not found; expired, discarded, or confirmed ones are
 * refused.
 */
class ConfirmPostProposal
{
    public function __construct(private CreatePost $createPost) {}

    public function execute(User $actor, Workspace $workspace, string $proposalId): Post
    {
        return DB::transaction(function () use ($actor, $workspace, $proposalId): Post {
            $proposal = $this->pendingProposal($actor, $workspace, $proposalId);

            $post = $this->createPost->execute($actor, $workspace, [
                'content' => $proposal->content,
                'targets' => array_map(fn (string $channelId): array => ['channel_id' => $channelId], $proposal->channel_ids),
                'scheduled_for' => $proposal->scheduled_for,
            ]);

            $proposal->forceFill(['status' => ProposalStatus::Confirmed, 'post_id' => $post->id])->save();

            return $post;
        });
    }

    private function pendingProposal(User $actor, Workspace $workspace, string $proposalId): AssistantPostProposal
    {
        $proposal = AssistantPostProposal::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $actor->id)
            ->whereKey($proposalId)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $proposal->isPending()) {
            throw new DomainException('This draft is no longer waiting for confirmation.', 'conflict_error', 'PROPOSAL_NOT_PENDING');
        }

        return $proposal;
    }
}
