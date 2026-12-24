<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

/** A callback that claims to come from the platform but is not signed with the app's secret. */
class InvalidSignedRequest extends DomainException
{
    public function __construct()
    {
        parent::__construct('The signed request could not be verified.', 'invalid_request_error', 'INVALID_SIGNED_REQUEST', 400);
    }
}
