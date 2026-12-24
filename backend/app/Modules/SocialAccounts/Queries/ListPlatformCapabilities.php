<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\SocialAccounts\Data\PlatformCapabilities;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;

class ListPlatformCapabilities
{
    public function __construct(private readonly SocialPlatformRegistry $registry) {}

    /** @return list<PlatformCapabilities> */
    public function execute(): array
    {
        return $this->registry->all();
    }
}
