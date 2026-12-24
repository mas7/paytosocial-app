<?php

namespace App\Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionPaymentActionRequiredNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $invoiceUrl)
    {
        $this->afterCommit();
        $this->onQueue('notifications');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'billing.payment_action_required';
    }

    /** @return array{invoice_url: string} */
    public function toArray(object $notifiable): array
    {
        return ['invoice_url' => $this->invoiceUrl];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your PayToSocial payment')
            ->line('Your bank needs you to confirm the $49 payment for your PayToSocial plan.')
            ->action('Confirm payment', $this->invoiceUrl)
            ->line('Confirm it to keep publishing without interruption.');
    }
}
