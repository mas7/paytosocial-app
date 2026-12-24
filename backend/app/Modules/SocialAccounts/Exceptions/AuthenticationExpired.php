<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

class AuthenticationExpired extends DomainException
{
    public function __construct()
    {
        parent::__construct('The social account authentication has expired.', 'authentication_error', 'PLATFORM_AUTHENTICATION_EXPIRED', 401);
    }
}
