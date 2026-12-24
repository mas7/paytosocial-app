<?php

namespace App\Modules\SocialAccounts\Http\Resources;

use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A login as the dashboard shows it ("connected via …"), with its channels
 * and their scheduled post counts when the Query loaded them. Never includes
 * tokens.
 *
 * @mixin SocialConnection
 */
class ConnectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider->value,
            'platforms' => array_map(fn ($platform): string => $platform->value, $this->provider->platforms()),
            'name' => $this->name,
            'avatar_url' => $this->avatar_url,
            'status' => $this->status->value,
            'token_expires_at' => $this->access_token_expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'channels' => $this->whenLoaded('channels', fn (): array => $this->channels->map(fn (Channel $channel): array => [
                'id' => $channel->id,
                'platform' => $channel->platform->value,
                'kind' => $channel->kind->value,
                'name' => $channel->name,
                'handle' => $channel->handle,
                'scheduled_posts' => (int) $channel->getAttribute('scheduled_posts'),
            ])->values()->all()),
        ];
    }
}
