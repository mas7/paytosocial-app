<?php

namespace App\Modules\SocialAccounts\Contracts;

use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\DestinationListing;

/** An integration whose destination listing can come back incomplete, and knows when it did. */
interface ListsPartialDestinations extends ListsDestinations
{
    /** Lists what destinations() lists, saying whether the listing is complete. */
    public function destinationListing(ConnectionCredentials $credentials): DestinationListing;
}
