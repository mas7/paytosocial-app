<?php

namespace App\Modules\Notifications\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContactMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'not_regex:/[\r\n]/'],
            'email' => ['required', 'string', 'email:rfc', 'max:200'],
            'topic' => ['required', 'string', 'in:general,support,billing,feature,partnership,other'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ];
    }

    /** @return array{name: string, email: string, topic: string, message: string} */
    public function message(): array
    {
        /** @var array{name: string, email: string, topic: string, message: string} */
        return $this->validated();
    }
}
