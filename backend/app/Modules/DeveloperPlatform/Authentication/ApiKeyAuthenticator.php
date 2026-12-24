<?php

namespace App\Modules\DeveloperPlatform\Authentication;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;

class ApiKeyAuthenticator
{
    public function authenticate(string $rawKey, ?string $clientIp): ?WorkspaceApiKey
    {
        if (preg_match('/^ptsl_live_[A-Za-z0-9]{20}$/D', $rawKey) !== 1) {
            return null;
        }

        $digest = hash('sha256', $rawKey);
        $apiKey = WorkspaceApiKey::with('workspace')->where('key_hash', $digest)->first();

        if (! $apiKey
            || ! hash_equals($apiKey->key_hash, $digest)
            || $apiKey->status !== 'active'
            || ($apiKey->expires_at !== null && ! $apiKey->expires_at->isFuture())
            || ($apiKey->ip_whitelist !== null && $apiKey->ip_whitelist !== []
                && (! is_string($clientIp) || ! in_array($clientIp, $apiKey->ip_whitelist, true)))) {
            return null;
        }

        $apiKey->forceFill(['last_used_at' => now()])->save();

        return $apiKey;
    }
}
