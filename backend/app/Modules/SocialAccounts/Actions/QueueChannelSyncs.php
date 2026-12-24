<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Jobs\SyncConnectionChannelsJob;
use App\Modules\SocialAccounts\Models\SocialConnection;

/**
 * Queues the daily channel sync: one job per active login that still has a
 * channel (removed logins and channels do not count) in a workspace that
 * can reach platforms. Jobs carry only the connection ID. Returns the
 * number of jobs queued.
 */
class QueueChannelSyncs
{
    public function __construct(private SubscriptionAccess $subscriptionAccess) {}

    public function execute(): int
    {
        $connections = SocialConnection::query()
            ->where('status', ConnectionStatus::Active)
            ->whereHas('channels')
            ->with('workspace')
            ->orderBy('id')
            ->get(['id', 'workspace_id']);

        $reachable = $connections
            ->unique('workspace_id')
            ->mapWithKeys(fn (SocialConnection $connection): array => [$connection->workspace_id => $this->subscriptionAccess->blockedReason($connection->workspace) === null]);
        $queued = $connections->filter(fn (SocialConnection $connection): bool => $reachable[$connection->workspace_id]);

        $queued->each(fn (SocialConnection $connection) => SyncConnectionChannelsJob::dispatch($connection->id));

        return $queued->count();
    }
}
