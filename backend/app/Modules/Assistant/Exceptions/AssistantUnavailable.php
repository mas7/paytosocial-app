<?php

namespace App\Modules\Assistant\Exceptions;

use App\Exceptions\DomainException;

class AssistantUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('The assistant is unavailable right now. Try again shortly.', 'service_unavailable', 'ASSISTANT_UNAVAILABLE', 503);
    }
}
