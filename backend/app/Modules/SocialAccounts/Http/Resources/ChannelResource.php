<?php

namespace App\Modules\SocialAccounts\Http\Resources;

use App\Modules\SocialAccounts\Models\Channel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A channel with its derived health, the login it is reached through and
 * its scheduled post count (zero unless the Query loaded it). Never includes
 * tokens.
 *
 * @mixin Channel
 */
class ChannelResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $connection = $this->socialConnection();
        $lastPostAt = $this->getAttribute('last_post_at');

        return [
            'id' => $this->id,
            'platform' => $this->platform->value,
            'kind' => $this->kind->value,
            'name' => $this->name,
            'handle' => $this->handle,
            'avatar_url' => $this->avatar_url,
            'status' => $this->status->value,
            'health_status' => $this->healthStatus(),
            'token_expires_at' => $this->tokenExpiresAt()?->toIso8601String(),
            'last_post_at' => is_string($lastPostAt) ? CarbonImmutable::parse($lastPostAt)->toIso8601String() : null,
            'scheduled_posts' => (int) $this->getAttribute('scheduled_posts'),
            'connection' => $connection === null ? null : [
                'id' => $connection->id,
                'provider' => $connection->provider->value,
                'name' => $connection->name,
                'status' => $connection->status->value,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
