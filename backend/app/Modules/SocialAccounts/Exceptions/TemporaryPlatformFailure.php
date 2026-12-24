<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

class TemporaryPlatformFailure extends DomainException
{
    public function __construct()
    {
        parent::__construct('The social platform is temporarily unavailable.', 'platform_error', 'PLATFORM_TEMPORARILY_UNAVAILABLE', 503);
    }
}
