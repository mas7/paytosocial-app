<?php

namespace Tests\Support;

use App\Modules\Assistant\Contracts\AiAssistant;
use App\Modules\Assistant\Data\AssistantReply;
use App\Modules\Assistant\Data\FunctionCall;
use Closure;

/** Answers with scripted replies and records every request it receives. */
final class FakeAssistant implements AiAssistant
{
    /** @var list<array{system: string, steps: list<array<string, mixed>>, tools: list<string>}> */
    public array $requests = [];

    /** @param list<AssistantReply|Closure> $replies */
    public function __construct(private array $replies = []) {}

    /** @param list<AssistantReply|Closure> $replies */
    public static function install(array $replies): self
    {
        $assistant = new self($replies);
        app()->instance(AiAssistant::class, $assistant);

        return $assistant;
    }

    public static function says(string $text): AssistantReply
    {
        return new AssistantReply($text, []);
    }

    /** @param array<string, mixed> $arguments */
    public static function calls(string $name, array $arguments, string $id = 'call-1'): AssistantReply
    {
        return new AssistantReply(null, [new FunctionCall($id, $name, $arguments, 'sig-'.$id)]);
    }

    public function respond(string $systemInstruction, array $steps, array $tools): AssistantReply
    {
        $this->requests[] = ['system' => $systemInstruction, 'steps' => $steps, 'tools' => array_map(fn ($tool): string => $tool->name(), $tools)];
        $reply = array_shift($this->replies) ?? self::says('Done.');

        return $reply instanceof Closure ? $reply($steps) : $reply;
    }

    /** @return list<array<string, mixed>> the function results sent back in the latest request */
    public function lastFunctionResults(): array
    {
        $steps = end($this->requests)['steps'] ?? [];

        return array_values(array_filter($steps, fn (array $step): bool => $step['role'] === 'function_result'));
    }
}
