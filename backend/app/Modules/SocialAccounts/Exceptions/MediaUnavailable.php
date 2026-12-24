<?php

namespace App\Modules\SocialAccounts\Exceptions;

use App\Exceptions\DomainException;

/** A post's media file could not be downloaded from storage, so nothing was sent to the platform. */
class MediaUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('The media file could not be downloaded.', 'media_error', 'MEDIA_UNAVAILABLE', 502);
    }
}
