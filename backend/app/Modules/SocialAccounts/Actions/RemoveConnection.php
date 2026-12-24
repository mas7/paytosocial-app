<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\Publishing\Actions\CancelChannelTargets;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Removes a login and every channel it reaches, in one transaction that
 * locks the workspace and then the login.
 *
 * It soft-deletes the login's channels (switched-off platforms included),
 * cancels their pending targets on scheduled posts through Publishing,
 * wipes the per-channel token of every channel_official row of the login
 * (rows of channels removed earlier too; the rows stay so a later add
 * restores the same channel), then wipes the login's tokens and
 * soft-deletes it. The tombstone is only restored when the same remote user
 * connects again. Works without a subscription: removing is cleanup.
 * Dispatches ChannelRemoved once per channel removed, after commit.
 */
class RemoveConnection
{
    public function __construct(private CancelChannelTargets $cancelTargets) {}

    /** @return array{removed_channels: int, cancelled_posts: int} */
    public function execute(Workspace $workspace, string $connectionId): array
    {
        return DB::transaction(function () use ($workspace, $connectionId): array {
            Workspace::query()
                ->whereKey($workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $connection = SocialConnection::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($connectionId)
                ->lockForUpdate()
                ->firstOrFail();

            $channels = Channel::query()
                ->where('workspace_id', $workspace->id)
                ->whereHas('official', fn ($official) => $official->where('connection_id', $connection->id))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $channels->each(fn (Channel $channel) => $channel->delete());
            $cancelledPosts = $this->cancelTargets->execute($workspace, $channels->modelKeys());

            ChannelOfficial::query()
                ->where('workspace_id', $workspace->id)
                ->where('connection_id', $connection->id)
                ->update(['access_token' => null, 'token_expires_at' => null]);
            $connection->forgetTokens();
            $connection->save();
            $connection->delete();

            $channels->each(fn (Channel $channel) => ChannelRemoved::dispatch($channel));

            return ['removed_channels' => $channels->count(), 'cancelled_posts' => $cancelledPosts];
        });
    }
}
