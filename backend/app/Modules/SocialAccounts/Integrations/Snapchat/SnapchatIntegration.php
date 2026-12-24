<?php

namespace App\Modules\SocialAccounts\Integrations\Snapchat;

use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;

/** Keeps Snapchat explicitly unavailable until its production publishing flow is approved. */
final class SnapchatIntegration
{
    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        throw new PermanentPlatformFailure;
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        throw new PermanentPlatformFailure;
    }

    public function refresh(TokenSet $tokens): TokenSet
    {
        throw new PermanentPlatformFailure;
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        throw new PermanentPlatformFailure;
    }
}
