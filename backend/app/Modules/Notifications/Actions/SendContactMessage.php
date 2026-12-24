<?php

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Notifications\ContactMessageNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Queues a website contact message to the support inbox. The recipient is
 * always the configured support address, so the form cannot be used to send
 * mail anywhere else.
 */
class SendContactMessage
{
    /** @param array{name: string, email: string, topic: string, message: string} $message */
    public function execute(array $message): void
    {
        Notification::route('mail', (string) config('paytosocial.support_email'))
            ->notify(new ContactMessageNotification($message['name'], $message['email'], $message['topic'], $message['message']));
    }
}
