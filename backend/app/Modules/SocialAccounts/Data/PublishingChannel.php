<?php

namespace App\Modules\SocialAccounts\Data;

use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;

/**
 * A channel ready to publish to: where it is on the platform and the token
 * to publish with, already resolved (the channel's own token, or its login's,
 * refreshed when it was about to expire), and the login route it was
 * connected through, which decides the API host for Instagram.
 */
final readonly class PublishingChannel
{
    public function __construct(
        public string $id,
        public SocialPlatform $platform,
        public ChannelKind $kind,
        public string $externalId,
        public string $name,
        public ?string $handle,
        private string $accessToken,
        public bool $hasOwnToken = false,
        public ?ConnectionProvider $route = null,
    ) {}

    public function accessToken(): string
    {
        return $this->accessToken;
    }
}
