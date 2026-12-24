<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

class PermanentPlatformFailure extends DomainException
{
    public function __construct(string $message = 'The social platform request cannot be completed.')
    {
        parent::__construct($message, 'platform_error', 'PLATFORM_REQUEST_FAILED', 502);
    }
}
