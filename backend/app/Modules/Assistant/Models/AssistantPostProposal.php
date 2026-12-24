<?php

namespace App\Modules\Assistant\Models;

use App\Modules\Assistant\Enums\ProposalStatus;
use App\Modules\SocialAccounts\Models\Channel;
use Database\Factories\AssistantPostProposalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A post the assistant drafted. It becomes a post only when its author confirms it. */
#[Fillable(['conversation_id', 'workspace_id', 'user_id', 'content', 'channel_ids', 'scheduled_for', 'status', 'expires_at'])]
class AssistantPostProposal extends Model
{
    /** @use HasFactory<AssistantPostProposalFactory> */
    use HasFactory, HasUuids;

    /** Proposals expire so a stale draft is never confirmed by accident. */
    public const LIFETIME_HOURS = 24;

    protected static function newFactory(): AssistantPostProposalFactory
    {
        return AssistantPostProposalFactory::new();
    }

    /** @return array{channel_ids: 'array', scheduled_for: 'immutable_datetime', status: ProposalStatus::class, expires_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'channel_ids' => 'array',
            'scheduled_for' => 'immutable_datetime',
            'status' => ProposalStatus::class,
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === ProposalStatus::Pending && $this->expires_at->isFuture();
    }

    /** @return Collection<int, Channel> */
    public function channels(): Collection
    {
        return Channel::query()
            ->where('workspace_id', $this->workspace_id)
            ->whereIn('id', $this->channel_ids)
            ->get();
    }
}
