<?php

namespace App\Modules\Notifications\Notifications;

use App\Modules\Identity\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** One notice per finished post that did not reach every account. */
class PostPublishFailedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<array{platform: string, account: string|null, status: string, reason: string|null, error_code: string|null}> $targets */
    public function __construct(
        public readonly string $postId,
        public readonly string $workspaceId,
        public readonly string $excerpt,
        public readonly array $targets,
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
        return 'post.publish_failed';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('A post was not published everywhere')
            ->line('Your post "'.Str::limit($this->excerpt, 80).'" was not published to every account:');

        foreach ($this->targets as $target) {
            $account = $target['account'] !== null ? " @{$target['account']}" : '';
            $outcome = $target['status'] === 'reconciliation_required' ? 'Needs review: ' : '';
            $message->line(ucfirst($target['platform']).$account.' — '.$outcome.($target['reason'] ?? 'Publishing failed.'));
        }

        return $message->action('Review the post', rtrim((string) config('paytosocial.frontend_url'), '/')."/dashboard/posts/{$this->postId}");
    }

    /** @return array{post_id: string, workspace_id: string, excerpt: string, targets: list<array{platform: string, account: string|null, status: string, reason: string|null, error_code: string|null}>} */
    public function toArray(object $notifiable): array
    {
        return [
            'post_id' => $this->postId,
            'workspace_id' => $this->workspaceId,
            'excerpt' => Str::limit($this->excerpt, 120),
            'targets' => $this->targets,
        ];
    }
}
