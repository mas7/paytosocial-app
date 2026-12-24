<?php

namespace App\Modules\Billing\Exceptions;

use App\Exceptions\DomainException;

class EmailVerificationRequired extends DomainException
{
    public function __construct(string $message = 'Verify your email address before connecting accounts or publishing during the free trial.')
    {
        parent::__construct($message, 'billing_error', 'EMAIL_VERIFICATION_REQUIRED', 403);
    }
}
