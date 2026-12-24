<?php

namespace App\Exceptions;

use RuntimeException;

class DomainException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorType = 'domain_error',
        public readonly string $errorCode = 'DOMAIN_ERROR',
        public readonly int $status = 409,
    ) {
        parent::__construct($message);
    }
}
