<?php

namespace App\Modules\SocialAccounts\Contracts;

use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;

interface ListsDestinations
{
    /**
     * Lists, live from the provider, what this login can publish to on the
     * integration's platform, with the reason when one cannot be published to.
     *
     * @return list<Destination>
     */
    public function destinations(ConnectionCredentials $credentials): array;
}
