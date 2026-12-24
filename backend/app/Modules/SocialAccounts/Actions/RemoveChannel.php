<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\Publishing\Actions\CancelChannelTargets;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Removes a channel from its workspace by soft-deleting it and dropping its
 * own token (a Facebook Page token), which nothing uses once it is removed.
 * In the same transaction its pending targets on scheduled posts are
 * cancelled through Publishing (CancelChannelTargets). Its login and its
 * published history stay; adding the same destination again restores it
 * with a fresh token. Works without a subscription: removing is cleanup.
 * Dispatches ChannelRemoved and returns the number of posts cancelled.
 */
class RemoveChannel
{
    public function __construct(private CancelChannelTargets $cancelTargets) {}

    public function execute(Workspace $workspace, string $channelId): int
    {
        return DB::transaction(function () use ($workspace, $channelId): int {
            Workspace::query()
                ->whereKey($workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $channel = Channel::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($channelId)
                ->lockForUpdate()
                ->firstOrFail();

            ChannelOfficial::query()
                ->whereKey($channel->id)
                ->update(['access_token' => null, 'token_expires_at' => null]);
            $channel->delete();
            $cancelledPosts = $this->cancelTargets->execute($workspace, [$channel->id]);

            ChannelRemoved::dispatch($channel);

            return $cancelledPosts;
        });
    }
}
