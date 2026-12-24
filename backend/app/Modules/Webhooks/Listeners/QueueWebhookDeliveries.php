<?php

namespace App\Modules\Webhooks\Listeners;

use App\Modules\Publishing\Events\PostCreated;
use App\Modules\Publishing\Events\PostDeleted;
use App\Modules\Publishing\Events\PostPublished;
use App\Modules\Publishing\Events\PostPublishFailed;
use App\Modules\Publishing\Events\PostPublishing;
use App\Modules\Publishing\Events\PostScheduled;
use App\Modules\SocialAccounts\Events\ChannelAdded;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Webhooks\Actions\QueueWebhookEvent;
use App\Modules\Webhooks\Enums\WebhookEventType;

/**
 * Turns committed domain events into webhook events. Payloads are thin: IDs
 * and status (plus the error code on post.failed), so receivers fetch
 * anything else through the API. The
 * account.* events are per channel: a login that needs reconnecting sends
 * one for each channel it reaches.
 */
class QueueWebhookDeliveries
{
    public function __construct(private QueueWebhookEvent $queueEvent) {}

    public function handle(
        PostCreated|PostScheduled|PostDeleted|PostPublishing|PostPublished|PostPublishFailed|ChannelAdded|ChannelRemoved|ConnectionNeedsReconnect $event,
    ): void {
        match (true) {
            $event instanceof PostCreated => $this->queuePost(WebhookEventType::PostCreated, $event),
            $event instanceof PostScheduled => $this->queuePost(WebhookEventType::PostScheduled, $event),
            $event instanceof PostDeleted => $this->queueEvent->execute(WebhookEventType::PostDeleted, $event->workspaceId, ['post_id' => $event->postId]),
            $event instanceof PostPublishing => $this->queueTarget(WebhookEventType::PostPublishing, $event),
            $event instanceof PostPublished => $this->queueTarget(WebhookEventType::PostPublished, $event),
            $event instanceof PostPublishFailed => $this->queueTarget(WebhookEventType::PostFailed, $event),
            $event instanceof ChannelAdded => $this->queueChannel(WebhookEventType::AccountConnected, $event->channel),
            $event instanceof ChannelRemoved => $this->queueChannel(WebhookEventType::AccountDisconnected, $event->channel),
            $event instanceof ConnectionNeedsReconnect => $this->queueConnectionChannels($event),
        };
    }

    private function queuePost(WebhookEventType $type, PostCreated|PostScheduled $event): void
    {
        $this->queueEvent->execute($type, $event->workspaceId, [
            'post_id' => $event->postId,
            'status' => $event->status,
            'scheduled_for' => $event->scheduledFor,
        ]);
    }

    private function queueTarget(WebhookEventType $type, PostPublishing|PostPublished|PostPublishFailed $event): void
    {
        $this->queueEvent->execute($type, $event->workspaceId, [
            'post_id' => $event->postId,
            'target_id' => $event->targetId,
            'platform' => $event->platform,
            'status' => $event->status,
            ...($event instanceof PostPublishFailed ? ['error_code' => $event->errorCode] : []),
        ]);
    }

    private function queueConnectionChannels(ConnectionNeedsReconnect $event): void
    {
        Channel::query()
            ->where('workspace_id', $event->connection->workspace_id)
            ->whereHas('official', fn ($query) => $query->where('connection_id', $event->connection->id))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->each(fn (Channel $channel) => $this->queueChannel(WebhookEventType::AccountReconnectRequired, $channel));
    }

    private function queueChannel(WebhookEventType $type, Channel $channel): void
    {
        $this->queueEvent->execute($type, $channel->workspace_id, [
            'channel_id' => $channel->id,
            'platform' => $channel->platform->value,
            'name' => $channel->name,
            'handle' => $channel->handle,
        ]);
    }
}
