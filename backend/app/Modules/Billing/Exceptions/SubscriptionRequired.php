<?php

namespace App\Modules\Billing\Exceptions;

use App\Exceptions\DomainException;

class SubscriptionRequired extends DomainException
{
    public function __construct()
    {
        parent::__construct('An active subscription or free trial is required.', 'billing_error', 'SUBSCRIPTION_REQUIRED', 402);
    }
}
