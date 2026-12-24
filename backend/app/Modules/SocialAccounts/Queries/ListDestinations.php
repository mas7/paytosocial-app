<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;

/**
 * The pick screen's list: a login's destinations on one platform, as one
 * provider listing returned them (SyncConnectionChannels fetches it), each
 * with the id of the channel it was already added as (not counting removed
 * channels), or null. Tokens are never part of the result.
 */
class ListDestinations
{
    /**
     * @param  list<Destination>  $destinations
     * @return list<array{external_id: string, platform: string, kind: string, name: string, handle: string|null, avatar_url: string|null, can_publish: bool, reason: string|null, channel_id: string|null}>
     */
    public function execute(SocialConnection $connection, SocialPlatform $platform, array $destinations): array
    {
        $added = ChannelOfficial::query()
            ->where('workspace_id', $connection->workspace_id)
            ->where('platform', $platform)
            ->whereIn('external_id', array_map(fn (Destination $destination): string => $destination->externalId, $destinations))
            ->whereHas('channel', fn ($query) => $query->whereNull('deleted_at'))
            ->pluck('channel_id', 'external_id');

        return array_map(fn (Destination $destination): array => [
            ...$destination->toArray(),
            'channel_id' => $added->get($destination->externalId),
        ], $destinations);
    }
}
