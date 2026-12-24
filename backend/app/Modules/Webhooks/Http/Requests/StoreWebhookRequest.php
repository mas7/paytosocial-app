<?php

namespace App\Modules\Webhooks\Http\Requests;

use App\Modules\Webhooks\Enums\WebhookEventType;
use App\Modules\Webhooks\Http\Requests\Concerns\AuthorizesWebhookAccess;
use App\Modules\Webhooks\Rules\PublicWebhookUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebhookRequest extends FormRequest
{
    use AuthorizesWebhookAccess;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'max:2048', new PublicWebhookUrl],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'distinct', Rule::enum(WebhookEventType::class)],
        ];
    }

    /** @return list<string> */
    public function events(): array
    {
        return array_values($this->validated('events'));
    }
}
