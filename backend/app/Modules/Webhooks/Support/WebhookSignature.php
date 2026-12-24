<?php

namespace App\Modules\Webhooks\Support;

/**
 * Standard Webhooks v1 symmetric signatures: HMAC-SHA256 over
 * "{id}.{timestamp}.{body}" with the base64 key after the whsec_ prefix,
 * sent as "v1,<base64 signature>".
 */
final class WebhookSignature
{
    public static function generateSecret(): string
    {
        return 'whsec_'.base64_encode(random_bytes(32));
    }

    public static function sign(string $secret, string $eventId, int $timestamp, string $body): string
    {
        $key = (string) base64_decode(substr($secret, strlen('whsec_')), true);

        return 'v1,'.base64_encode(hash_hmac('sha256', "{$eventId}.{$timestamp}.{$body}", $key, true));
    }
}
