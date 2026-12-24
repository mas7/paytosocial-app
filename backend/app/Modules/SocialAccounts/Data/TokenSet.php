<?php

namespace App\Modules\SocialAccounts\Data;

use Carbon\CarbonImmutable;

final readonly class TokenSet
{
    public function __construct(
        private string $accessToken,
        private ?string $refreshToken,
        private ?CarbonImmutable $accessTokenExpiresAt,
        private ?CarbonImmutable $refreshTokenExpiresAt,
    ) {}

    public function accessToken(): string
    {
        return $this->accessToken;
    }

    public function refreshToken(): ?string
    {
        return $this->refreshToken;
    }

    public function accessTokenExpiresAt(): ?CarbonImmutable
    {
        return $this->accessTokenExpiresAt;
    }

    public function refreshTokenExpiresAt(): ?CarbonImmutable
    {
        return $this->refreshTokenExpiresAt;
    }
}
