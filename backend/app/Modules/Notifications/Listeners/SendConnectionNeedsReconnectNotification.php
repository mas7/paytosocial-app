<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Notifications\ConnectionNeedsReconnectNotification;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use App\Modules\Workspaces\Queries\WorkspaceManagers;
use Illuminate\Support\Facades\Notification;

/** Tells the workspace owner and admins, who can reconnect logins, once per login that needs reconnecting. */
class SendConnectionNeedsReconnectNotification
{
    public function __construct(private WorkspaceManagers $workspaceManagers) {}

    public function handle(ConnectionNeedsReconnect $event): void
    {
        $connection = $event->connection;

        Notification::send($this->workspaceManagers->execute($connection->workspace_id), new ConnectionNeedsReconnectNotification(
            $connection->id,
            $connection->workspace_id,
            $connection->provider->tokenPlatform()->value,
            $connection->name,
        ));
    }
}
