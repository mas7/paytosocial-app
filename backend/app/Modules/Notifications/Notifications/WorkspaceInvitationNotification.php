<?php

namespace App\Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Carries the raw invitation token, so the queued job is encrypted. */
class WorkspaceInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceName,
        public readonly string $inviterName,
        public readonly string $role,
        private readonly string $token,
    ) {
        $this->afterCommit();
        $this->onQueue('notifications');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $inviter = $this->plainName($this->inviterName, 'Someone');
        $workspace = $this->plainName($this->workspaceName, 'a workspace');

        return (new MailMessage)
            ->subject("{$inviter} invited you to {$workspace} on PayToSocial")
            ->line("{$inviter} invited you to join {$workspace} as {$this->role}.")
            ->action('Accept invitation', rtrim((string) config('paytosocial.frontend_url'), '/')."/invite/{$this->token}")
            ->line('This invitation expires in 7 days. If you were not expecting it, you can ignore this email.');
    }

    /**
     * People choose these names, and the email goes to strangers. Mail lines are
     * Markdown and mail apps turn bare domains into links, so a name keeps its
     * words but nothing that could become a link or formatting.
     */
    private function plainName(string $name, string $fallback): string
    {
        $name = (string) preg_replace([
            '~[a-z][a-z0-9+.-]*://~iu',
            '~[\[\]()<>{}*_`|\\\\\~#!/@:^=\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]~u',
            '~(?<=[\p{L}\p{N}-])\.(?=[\p{L}\p{N}]{2})~u',
        ], ' ', $name);
        $name = Str::limit(ltrim(Str::squish($name), " -+.,'\""), 60);

        return $name === '' ? $fallback : $name;
    }
}
