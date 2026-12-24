<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

class RateLimited extends DomainException
{
    public function __construct()
    {
        parent::__construct('The social platform rate limit was exceeded.', 'rate_limit_error', 'PLATFORM_RATE_LIMITED', 429);
    }
}
