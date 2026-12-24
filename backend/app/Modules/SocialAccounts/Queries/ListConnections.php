<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * A workspace's logins, newest first, for "Use <name>'s login" and for the
 * removal confirmation: each with its channels (not removed) and how many
 * scheduled posts are still to go to each. Removed logins are not listed.
 */
class ListConnections
{
    /** @return Collection<int, SocialConnection> */
    public function execute(Workspace $workspace): Collection
    {
        return SocialConnection::query()
            ->where('workspace_id', $workspace->id)
            ->with(['channels' => fn (Relation $channels) => $this->channelsWithCounts($channels)])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  Relation<Channel, SocialConnection, *>  $channels
     * @return Builder<Channel>
     */
    private function channelsWithCounts(Relation $channels): Builder
    {
        return $channels->getQuery()
            ->withScheduledPostCount()
            ->orderBy('channels.created_at')
            ->orderBy('channels.id');
    }
}
