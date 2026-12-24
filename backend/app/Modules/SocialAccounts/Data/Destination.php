<?php

namespace App\Modules\SocialAccounts\Data;

use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\SocialPlatform;

/**
 * One place a login can publish to, as the provider lists it right now. The
 * per-destination token (a Facebook Page token) is only readable through
 * accessToken() and never part of toArray().
 */
final readonly class Destination
{
    public function __construct(
        public string $externalId,
        public SocialPlatform $platform,
        public ChannelKind $kind,
        public string $name,
        public ?string $handle,
        public ?string $avatarUrl,
        public bool $canPublish = true,
        public ?string $reason = null,
        private ?string $accessToken = null,
    ) {}

    public function accessToken(): ?string
    {
        return $this->accessToken;
    }

    /** @return array{external_id: string, platform: string, kind: string, name: string, handle: string|null, avatar_url: string|null, can_publish: bool, reason: string|null} */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'platform' => $this->platform->value,
            'kind' => $this->kind->value,
            'name' => $this->name,
            'handle' => $this->handle,
            'avatar_url' => $this->avatarUrl,
            'can_publish' => $this->canPublish,
            'reason' => $this->reason,
        ];
    }
}
