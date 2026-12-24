<?php

namespace App\Modules\Publishing\Data;

/**
 * What a provider reports after a publish call: either the live post's ID and
 * URL, or a reference to an accepted post it has not confirmed yet.
 */
final readonly class PublishResult
{
    public function __construct(
        public ?string $platformPostId,
        public ?string $platformPostUrl,
        public ?string $providerReference = null,
    ) {}

    public static function processing(string $providerReference): self
    {
        return new self(null, null, $providerReference);
    }

    public function isProcessing(): bool
    {
        return $this->platformPostId === null;
    }
}
