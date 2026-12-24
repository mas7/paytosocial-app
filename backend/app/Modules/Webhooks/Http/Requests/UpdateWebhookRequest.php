<?php

namespace App\Modules\Webhooks\Http\Requests;

use App\Modules\Webhooks\Enums\WebhookEventType;
use App\Modules\Webhooks\Http\Requests\Concerns\AuthorizesWebhookAccess;
use App\Modules\Webhooks\Rules\PublicWebhookUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWebhookRequest extends FormRequest
{
    use AuthorizesWebhookAccess;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'url' => ['sometimes', 'string', 'max:2048', new PublicWebhookUrl],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'distinct', Rule::enum(WebhookEventType::class)],
            'status' => ['sometimes', 'string', 'in:active,disabled'],
        ];
    }

    /** @return array{url?: string, events?: list<string>, status?: string} */
    public function changes(): array
    {
        /** @var array{url?: string, events?: list<string>, status?: string} */
        return $this->validated();
    }
}
