<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

/**
 * A workspace's channels customers may see: not removed and on a platform
 * staff have not switched off, newest first, with their login loaded, the
 * time each last published and how many scheduled posts are still to go to
 * it. Also counts the scheduled posts going to unhealthy channels, for the
 * dashboard's warnings.
 */
class ListChannels
{
    /** @return Collection<int, Channel> */
    public function execute(Workspace $workspace): Collection
    {
        return Channel::query()
            ->where('workspace_id', $workspace->id)
            ->onEnabledPlatforms()
            ->with('official.socialConnection')
            ->withMax('publishedTargets as last_post_at', 'published_at')
            ->withScheduledPostCount()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Distinct scheduled posts with a pending target on a channel that is not
     * removed and needs reconnecting (itself or through its login, unless it
     * lost access), or that PayToSocial lost access to. A post going to both
     * kinds counts in both.
     *
     * @return array{needs_reconnect: int, lost_access: int}
     */
    public function unhealthyScheduledPosts(Workspace $workspace): array
    {
        $needsReconnect = ChannelStatus::NeedsReconnect->value;
        $lostAccess = ChannelStatus::LostAccess->value;
        $loginNeedsReconnect = ConnectionStatus::NeedsReconnect->value;

        $counts = PublishingTarget::query()
            ->awaitingScheduledPost()
            ->where('publishing_targets.workspace_id', $workspace->id)
            ->join('channels', 'channels.id', '=', 'publishing_targets.channel_id')
            ->whereNull('channels.deleted_at')
            ->leftJoin('channel_official', 'channel_official.channel_id', '=', 'channels.id')
            ->leftJoin('social_connections', fn ($join) => $join
                ->on('social_connections.id', '=', 'channel_official.connection_id')
                ->whereNull('social_connections.deleted_at'))
            ->selectRaw(
                'count(distinct case when channels.status <> ? and (channels.status = ? or social_connections.status = ?) then publishing_targets.post_id end) as needs_reconnect,
                 count(distinct case when channels.status = ? then publishing_targets.post_id end) as lost_access',
                [$lostAccess, $needsReconnect, $loginNeedsReconnect, $lostAccess],
            )
            ->toBase()
            ->first();

        return [
            'needs_reconnect' => (int) ($counts->needs_reconnect ?? 0),
            'lost_access' => (int) ($counts->lost_access ?? 0),
        ];
    }
}
