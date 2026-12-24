<?php

namespace App\Modules\SocialAccounts\Data;

use App\Modules\SocialAccounts\Enums\SocialPlatform;

final readonly class PlatformCapabilities
{
    /** @param list<string> $features */
    public function __construct(
        public SocialPlatform $platform,
        public string $name,
        public string $icon,
        public array $features,
        public int $maxContentLength,
        public int $maxImages,
        public int $maxVideos,
        public string $status,
        public ?string $notes = null,
        public bool $supportsOAuth = true,
        public bool $supportsTokenRefresh = true,
        public bool $supportsPublishing = true,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->platform->value,
            'name' => $this->name,
            'icon' => $this->icon,
            'features' => $this->features,
            'max_content_length' => $this->maxContentLength,
            'max_images' => $this->maxImages,
            'max_videos' => $this->maxVideos,
            'status' => $this->status,
            'notes' => $this->notes,
            'supports_oauth' => $this->supportsOAuth,
            'supports_token_refresh' => $this->supportsTokenRefresh,
            'supports_publishing' => $this->supportsPublishing,
        ];
    }
}
