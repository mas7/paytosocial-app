<?php

namespace App\Modules\Notifications\Notifications;

use App\Modules\Identity\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WebhookEndpointFailedNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $webhookId,
        public readonly string $workspaceId,
        public readonly string $url,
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
        return 'webhook.endpoint_failed';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('A webhook endpoint stopped receiving events')
            ->line("Ten deliveries in a row to {$this->url} failed after every retry, so PayToSocial stopped sending events to it.")
            ->line('Fix the endpoint, then enable it again to resume deliveries.')
            ->action('Review webhooks', rtrim((string) config('paytosocial.frontend_url'), '/').'/dashboard/integrations');
    }

    /** @return array{webhook_id: string, workspace_id: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['webhook_id' => $this->webhookId, 'workspace_id' => $this->workspaceId, 'url' => $this->url];
    }
}
