<?php

namespace App\Modules\Billing\Exceptions;

use App\Exceptions\DomainException;

class AlreadySubscribed extends DomainException
{
    public function __construct()
    {
        parent::__construct('You already have an active subscription.', 'billing_error', 'ALREADY_SUBSCRIBED', 409);
    }
}
