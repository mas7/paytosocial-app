<?php

namespace App\Modules\Notifications\Notifications;

use App\Modules\Identity\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A login stopped working. Stored with the type the dashboard already
 * renders (social_account.reconnect_required); account_username carries the
 * login's name.
 */
class ConnectionNeedsReconnectNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $connectionId,
        public readonly string $workspaceId,
        public readonly string $platform,
        public readonly string $connectionName,
    ) {
        $this->afterCommit();
        $this->onQueue('notifications');
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return $notifiable->wantsEmailNotifications() ? ['database', 'mail'] : ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'social_account.reconnect_required';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $login = ucfirst($this->platform)." ({$this->connectionName})";

        return (new MailMessage)
            ->subject("Reconnect {$login} to keep publishing")
            ->line("The {$login} login stopped accepting posts from PayToSocial, usually because its authorization expired or was revoked.")
            ->line('Scheduled posts to the channels it reaches will fail until it is reconnected.')
            ->action('Reconnect the login', rtrim((string) config('paytosocial.frontend_url'), '/').'/dashboard/accounts');
    }

    /** @return array{connection_id: string, workspace_id: string, platform: string, account_username: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'connection_id' => $this->connectionId,
            'workspace_id' => $this->workspaceId,
            'platform' => $this->platform,
            'account_username' => $this->connectionName,
        ];
    }
}
