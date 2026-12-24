<?php

namespace App\Modules\Assistant\Integrations\Gemini;

use App\Modules\Assistant\Contracts\AiAssistant;
use App\Modules\Assistant\Contracts\AssistantTool;
use App\Modules\Assistant\Data\AssistantReply;
use App\Modules\Assistant\Data\FunctionCall;
use App\Modules\Assistant\Exceptions\AssistantUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use LogicException;
use stdClass;

/**
 * Calls the Gemini Interactions API statelessly (store=false): Google keeps
 * nothing, and every request carries the full history, the system
 * instruction, and the tools. Any provider error, including its message,
 * becomes AssistantUnavailable.
 */
final class GeminiAssistant implements AiAssistant
{
    public function respond(string $systemInstruction, array $steps, array $tools): AssistantReply
    {
        $config = config('services.gemini');
        $body = [
            'model' => $config['model'],
            'system_instruction' => $systemInstruction,
            'input' => array_map($this->toInteractionStep(...), $steps),
            'store' => false,
            'generation_config' => ['max_output_tokens' => 1024],
        ];

        if ($tools !== []) {
            $body['tools'] = array_map(fn (AssistantTool $tool): array => [
                'type' => 'function',
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->parameters(),
            ], $tools);
        }

        try {
            $response = Http::timeout(60)
                ->withHeaders(['x-goog-api-key' => (string) $config['api_key']])
                ->post(rtrim((string) $config['base_url'], '/').'/interactions', $body);
        } catch (ConnectionException) {
            throw new AssistantUnavailable;
        }

        $outputSteps = $response->json('steps');

        if ($response->failed() || ! is_array($outputSteps)) {
            throw new AssistantUnavailable;
        }

        return $this->toReply($outputSteps);
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function toInteractionStep(array $step): array
    {
        return match ($step['role']) {
            'user' => ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => $step['text']]]],
            'model' => ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $step['text']]]],
            'function_call' => array_filter([
                'type' => 'function_call',
                'id' => $step['id'],
                'name' => $step['name'],
                // An empty argument list must still be a JSON object.
                'arguments' => $step['arguments'] === [] ? new stdClass : $step['arguments'],
                'signature' => $step['signature'] ?? null,
            ], fn (mixed $value): bool => $value !== null),
            'function_result' => [
                'type' => 'function_result',
                'call_id' => $step['call_id'],
                'name' => $step['name'],
                'result' => $step['result'],
                'is_error' => $step['is_error'],
            ],
            default => throw new LogicException('Unknown assistant step role.'),
        };
    }

    /** @param array<int, mixed> $steps */
    private function toReply(array $steps): AssistantReply
    {
        $text = '';
        $calls = [];

        foreach ($steps as $step) {
            $type = is_array($step) ? ($step['type'] ?? null) : null;

            if ($type === 'model_output') {
                foreach ($step['content'] ?? [] as $content) {
                    $text .= ($content['type'] ?? null) === 'text' ? (string) ($content['text'] ?? '') : '';
                }
            }

            if ($type === 'function_call' && is_string($step['id'] ?? null) && is_string($step['name'] ?? null)) {
                $arguments = $step['arguments'] ?? [];
                $calls[] = new FunctionCall($step['id'], $step['name'], is_array($arguments) ? $arguments : [], is_string($step['signature'] ?? null) ? $step['signature'] : null);
            }
        }

        return new AssistantReply($calls === [] ? $text : ($text === '' ? null : $text), $calls);
    }
}
