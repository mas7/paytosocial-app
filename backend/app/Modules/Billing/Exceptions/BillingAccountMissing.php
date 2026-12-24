<?php

namespace App\Modules\Billing\Exceptions;

use App\Exceptions\DomainException;

class BillingAccountMissing extends DomainException
{
    public function __construct()
    {
        parent::__construct('There is no billing account to manage yet.', 'billing_error', 'BILLING_ACCOUNT_MISSING', 409);
    }
}
