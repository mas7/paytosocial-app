<?php

namespace App\Logging;

use RuntimeException;

/** Stands in for a failed job's exception so the stored text has no secrets. */
final class RedactedException extends RuntimeException
{
    public function __construct(private readonly string $summary)
    {
        parent::__construct($summary);
    }

    public function __toString(): string
    {
        return $this->summary;
    }
}
