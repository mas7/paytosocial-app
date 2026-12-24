<?php

namespace App\Modules\Webhooks\Enums;

/** The events customers can subscribe to. Names follow the legacy contract, except account.reconnect_required (decided 2026-10-10). */
enum WebhookEventType: string
{
    case PostCreated = 'post.created';
    case PostScheduled = 'post.scheduled';
    case PostPublishing = 'post.publishing';
    case PostPublished = 'post.published';
    case PostFailed = 'post.failed';
    case PostDeleted = 'post.deleted';
    case AccountConnected = 'account.connected';
    case AccountDisconnected = 'account.disconnected';
    case AccountReconnectRequired = 'account.reconnect_required';
}
