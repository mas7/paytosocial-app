<?php

namespace App\Modules\Assistant\Contracts;

use App\Modules\Assistant\Data\AssistantReply;

/**
 * The external language model. Steps are the conversation so far:
 * ['role' => 'user'|'model', 'text' => …],
 * ['role' => 'function_call', 'id', 'name', 'arguments', 'signature'],
 * ['role' => 'function_result', 'call_id', 'name', 'result', 'is_error'].
 */
interface AiAssistant
{
    /**
     * @param  list<array<string, mixed>>  $steps
     * @param  list<AssistantTool>  $tools
     */
    public function respond(string $systemInstruction, array $steps, array $tools): AssistantReply;
}
