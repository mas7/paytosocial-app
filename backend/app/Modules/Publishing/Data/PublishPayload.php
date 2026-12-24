<?php

namespace App\Modules\Publishing\Data;

final readonly class PublishPayload
{
    /** @param list<string> $mediaUrls @param array<string, mixed>|null $platformSettings */
    public function __construct(
        public string $content,
        public array $mediaUrls = [],
        public ?array $platformSettings = null,
    ) {}
}
