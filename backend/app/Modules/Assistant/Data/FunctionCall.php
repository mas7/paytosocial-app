<?php

namespace App\Modules\Assistant\Data;

/** A tool call the model asked for. The signature must be sent back unchanged with the call. */
final readonly class FunctionCall
{
    /** @param array<string, mixed> $arguments */
    public function __construct(
        public string $id,
        public string $name,
        public array $arguments,
        public ?string $signature = null,
    ) {}
}
