<?php

namespace App\Modules\SocialAccounts\Integrations\Support;

use App\Modules\SocialAccounts\Exceptions\InvalidSignedRequest;

/**
 * Reads the signed_request Meta posts to uninstall and data deletion callbacks:
 * base64url(signature) . '.' . base64url(JSON payload), where the signature is the
 * HMAC-SHA256 of the encoded payload keyed with the app secret.
 */
final class MetaSignedRequest
{
    /** The platform user the request is about, once the signature checks out. */
    public static function userId(string $signedRequest, string $secret): string
    {
        $parts = explode('.', $signedRequest, 2);
        if ($secret === '' || count($parts) !== 2) {
            throw new InvalidSignedRequest;
        }

        [$signature, $payload] = $parts;
        $expected = hash_hmac('sha256', $payload, $secret, true);
        if (! hash_equals($expected, self::decode($signature))) {
            throw new InvalidSignedRequest;
        }

        $data = json_decode(self::decode($payload), true);
        $userId = is_array($data) ? ($data['user_id'] ?? null) : null;
        if (! is_array($data) || ($data['algorithm'] ?? null) !== 'HMAC-SHA256' || ! (is_string($userId) || is_int($userId)) || (string) $userId === '') {
            throw new InvalidSignedRequest;
        }

        return (string) $userId;
    }

    private static function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
