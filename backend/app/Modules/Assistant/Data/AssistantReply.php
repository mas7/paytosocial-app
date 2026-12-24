<?php

namespace App\Modules\Assistant\Data;

/** The model's answer: final text, or tool calls to run before asking again. */
final readonly class AssistantReply
{
    /** @param list<FunctionCall> $functionCalls */
    public function __construct(
        public ?string $text,
        public array $functionCalls,
    ) {}
}
