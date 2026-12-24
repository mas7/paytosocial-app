<?php

namespace App\Modules\Webhooks\Http\Requests;

use App\Modules\Webhooks\Http\Requests\Concerns\AuthorizesWebhookAccess;
use Illuminate\Foundation\Http\FormRequest;

/** Reads, deletes, and redeliveries: authorization only. */
class ManageWebhooksRequest extends FormRequest
{
    use AuthorizesWebhookAccess;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function limit(): int
    {
        return (int) $this->validated('limit', 50);
    }
}
