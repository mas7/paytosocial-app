<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

/**
 * A step before the post goes live (an upload, a container, a token lookup)
 * hit a temporary error or an unreadable reply. Nothing was published, so
 * the post can safely be published again.
 */
class PublicationNotStarted extends DomainException
{
    public function __construct(DomainException $cause)
    {
        parent::__construct(
            "The upload to the platform was interrupted ({$cause->errorCode}). Nothing was published; try again.",
            'platform_error',
            'PLATFORM_UPLOAD_FAILED',
            502,
        );
    }
}
