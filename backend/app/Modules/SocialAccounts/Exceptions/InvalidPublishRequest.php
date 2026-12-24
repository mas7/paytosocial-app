<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

/** The post does not meet the platform's requirements, so nothing was sent to it. */
class InvalidPublishRequest extends DomainException
{
    public function __construct(string $message = "The post does not meet this platform's requirements.")
    {
        parent::__construct($message, 'validation_error', 'PUBLISH_REQUEST_INVALID', 422);
    }
}
