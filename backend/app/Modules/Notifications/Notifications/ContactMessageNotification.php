<?php

namespace App\Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A website contact message for the support inbox. It only ever goes to the
 * configured support address; the sender is just the reply-to address.
 */
class ContactMessageNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly string $topic,
        public readonly string $message,
    ) {
        $this->onQueue('notifications');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("[{$this->topic}] {$this->name} via paytosocial.com")
            ->replyTo($this->email, $this->name);

        foreach (preg_split('/\R/', $this->message) ?: [] as $line) {
            if (trim($line) !== '') {
                $mail->line($line);
            }
        }

        return $mail->line("From: {$this->name} <{$this->email}>");
    }
}
