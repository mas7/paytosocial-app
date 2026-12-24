<?php

namespace App\Modules\Notifications\Notifications;

use App\Modules\Billing\Enums\TrialReminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Billing notice, so it is sent whatever the email preference. */
class TrialEndingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly TrialReminder $stage)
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
        return 'billing.trial_ending';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $price = '$'.number_format((int) config('paytosocial.billing.price_cents') / 100);

        $message = match ($this->stage) {
            TrialReminder::SevenDays => (new MailMessage)
                ->subject('Your PayToSocial trial ends in 7 days')
                ->line("Your free trial ends in 7 days. Subscribe for {$price} a month to keep publishing."),
            TrialReminder::OneDay => (new MailMessage)
                ->subject('Your PayToSocial trial ends tomorrow')
                ->line("Your free trial ends tomorrow. Subscribe for {$price} a month so scheduled posts keep going out."),
            TrialReminder::Ended => (new MailMessage)
                ->subject('Your PayToSocial trial has ended')
                ->line('Your free trial has ended. Your posts and accounts are safe, but nothing will be published until you subscribe.'),
        };

        return $message->action('Choose your plan', rtrim((string) config('paytosocial.frontend_url'), '/').'/dashboard/billing');
    }

    /** @return array{stage: string} */
    public function toArray(object $notifiable): array
    {
        return ['stage' => $this->stage->value];
    }
}
