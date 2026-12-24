<?php

namespace App\Modules\Assistant\Contracts;

use App\Modules\Assistant\Data\AssistantContext;

/** A function the model may call. Tools run as the signed-in user, in the request's workspace. */
interface AssistantTool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON Schema for the arguments */
    public function parameters(): array;

    /**
     * Expected refusals are returned as ['error' => message] so the model can explain them.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(AssistantContext $context, array $arguments): array;
}
