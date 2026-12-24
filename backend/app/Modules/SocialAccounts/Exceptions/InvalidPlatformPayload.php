<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

class InvalidPlatformPayload extends DomainException
{
    public function __construct()
    {
        parent::__construct('The social platform returned an invalid response.', 'platform_error', 'INVALID_PLATFORM_PAYLOAD', 502);
    }
}
