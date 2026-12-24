<?php

namespace App\Modules\Assistant\Http\Requests;

class SendAssistantMessageRequest extends AssistantRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:4000'],
            'conversation_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
