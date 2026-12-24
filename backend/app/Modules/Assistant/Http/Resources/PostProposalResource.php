<?php

namespace App\Modules\Assistant\Http\Resources;

use App\Modules\Assistant\Models\AssistantPostProposal;
use App\Modules\SocialAccounts\Models\Channel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssistantPostProposal */
class PostProposalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'targets' => $this->channels()->map(fn (Channel $channel): array => [
                'channel_id' => $channel->id,
                'platform' => $channel->platform->value,
                'name' => $channel->name,
                'handle' => $channel->handle,
            ])->values()->all(),
            'scheduled_for' => $this->scheduled_for?->toIso8601String(),
            'status' => $this->status->value,
            'post_id' => $this->post_id,
            'expires_at' => $this->expires_at->toIso8601String(),
        ];
    }
}
