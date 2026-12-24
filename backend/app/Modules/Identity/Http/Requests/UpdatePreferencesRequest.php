<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'date_format' => ['sometimes', 'string', Rule::in(['MM/DD/YYYY', 'DD/MM/YYYY', 'YYYY-MM-DD'])],
            'email_notifications' => ['sometimes', 'boolean'],
            'post_reminders' => ['sometimes', 'boolean'],
            'weekly_reports' => ['sometimes', 'boolean'],
        ];
    }
}
