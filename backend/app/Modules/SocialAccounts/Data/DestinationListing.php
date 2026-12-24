<?php

namespace App\Modules\SocialAccounts\Data;

use App\Modules\SocialAccounts\Enums\SocialPlatform;

/**
 * What a login can publish to, as one provider listing returned it, and
 * whether that listing is known to be complete. A partial listing (a
 * Facebook login whose Business Manager Pages could not all be read) is
 * still shown, but a sync never marks a channel missing from it lost_access.
 */
final readonly class DestinationListing
{
    /** @param list<Destination> $destinations */
    public function __construct(
        public array $destinations,
        public bool $complete = true,
    ) {}

    public function forPlatform(SocialPlatform $platform): self
    {
        return new self(
            array_values(array_filter($this->destinations, fn (Destination $destination): bool => $destination->platform === $platform)),
            $this->complete,
        );
    }
}
