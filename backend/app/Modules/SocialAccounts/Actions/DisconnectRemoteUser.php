<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use Illuminate\Support\Facades\DB;

/**
 * Someone removed the app from their account on the platform (Meta's uninstall
 * callback). Every workspace's login for that remote user loses its tokens and
 * asks for a new sign-in; its channels and posts stay, so signing in again
 * picks up where it left off.
 */
class DisconnectRemoteUser
{
    /** @return int the logins disconnected */
    public function execute(ConnectionProvider $provider, string $remoteUserId): int
    {
        return DB::transaction(function () use ($provider, $remoteUserId): int {
            $connections = SocialConnection::query()
                ->where('provider', $provider)
                ->where('remote_user_id', $remoteUserId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $connections->each(function (SocialConnection $connection): void {
                $connection->forgetTokens();
                $connection->requireReconnect();
                $connection->save();
            });

            ChannelOfficial::query()
                ->whereIn('connection_id', $connections->modelKeys())
                ->update(['access_token' => null, 'token_expires_at' => null]);

            return $connections->count();
        });
    }
}
