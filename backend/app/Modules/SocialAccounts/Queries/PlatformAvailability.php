<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Exceptions\DomainException;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\PlatformSetting;

/**
 * Whether staff have a social platform switched on. A switched-off platform cannot be connected,
 * targeted or published to, and its accounts are hidden from customers.
 */
class PlatformAvailability
{
    public function __construct(private SocialPlatformRegistry $platforms) {}

    public function isEnabled(SocialPlatform $platform): bool
    {
        return ! PlatformSetting::query()->whereKey($platform->value)->where('enabled', false)->exists();
    }

    public function ensureEnabled(SocialPlatform $platform): void
    {
        if (! $this->isEnabled($platform)) {
            throw new DomainException($this->unavailableMessage($platform), 'conflict_error', 'PLATFORM_DISABLED', 409);
        }
    }

    /** The one message customers see for a switched-off platform. */
    public function unavailableMessage(SocialPlatform $platform): string
    {
        return "{$this->platforms->get($platform)->name} isn't available on PayToSocial right now.";
    }
}
