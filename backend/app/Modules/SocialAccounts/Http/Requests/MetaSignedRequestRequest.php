<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A platform callback from Meta: it is authorised by its signature, checked by the action. */
class MetaSignedRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['signed_request' => ['required', 'string', 'max:8192']];
    }

    public function signedRequest(): string
    {
        return (string) $this->validated('signed_request');
    }
}
