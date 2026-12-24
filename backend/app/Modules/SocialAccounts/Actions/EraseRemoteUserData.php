<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialDataDeletion;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Someone asked the platform to have their data deleted (Meta's data deletion
 * callback). Every login for that remote user, removed ones included, is
 * removed the usual way (channels removed, scheduled posts to them cancelled,
 * tokens wiped), then what identified the person is overwritten: the remote id,
 * name and picture of the logins, and the name, handle, picture and platform id
 * of their channels. Published post history stays, no longer linked to them.
 * Returns the receipt Meta shows them; it does not record who asked.
 */
class EraseRemoteUserData
{
    public function __construct(private RemoveConnection $removeConnection, private CacheProfileImage $profileImages) {}

    public function execute(ConnectionProvider $provider, string $remoteUserId): SocialDataDeletion
    {
        $live = SocialConnection::query()
            ->where('provider', $provider)
            ->where('remote_user_id', $remoteUserId)
            ->get(['id', 'workspace_id']);

        foreach ($live as $connection) {
            $this->removeConnection->execute(Workspace::query()->findOrFail($connection->workspace_id), $connection->id);
        }

        return DB::transaction(function () use ($provider, $remoteUserId): SocialDataDeletion {
            $label = 'Deleted '.ucfirst($provider->value).' account';
            $connections = SocialConnection::withTrashed()
                ->where('provider', $provider)
                ->where('remote_user_id', $remoteUserId)
                ->lockForUpdate()
                ->get();

            foreach ($connections as $connection) {
                $channelIds = ChannelOfficial::query()->where('connection_id', $connection->id)->pluck('channel_id');

                Channel::withTrashed()->whereKey($channelIds)->get()->each(function (Channel $channel): void {
                    if ($channel->official !== null) {
                        $this->profileImages->forget($channel->workspace_id, $channel->platform->value.':'.$channel->official->external_id);
                    }
                    $channel->forceFill(['name' => 'Deleted '.ucfirst($channel->platform->value).' account', 'handle' => null, 'avatar_url' => null])->save();
                });
                ChannelOfficial::query()->where('connection_id', $connection->id)->get()->each(function (ChannelOfficial $official): void {
                    $official->forceFill(['external_id' => 'deleted:'.$official->channel_id, 'access_token' => null, 'token_expires_at' => null])->save();
                });

                $this->profileImages->forget($connection->workspace_id, 'login:'.$connection->provider->value.':'.$connection->remote_user_id);
                $connection->forgetTokens();
                $connection->forceFill(['remote_user_id' => 'deleted:'.$connection->id, 'name' => $label, 'avatar_url' => null])->save();
            }

            return SocialDataDeletion::query()->create([
                'provider' => $provider,
                'confirmation_code' => Str::upper(Str::random(12)),
                'completed_at' => now(),
            ]);
        });
    }
}
