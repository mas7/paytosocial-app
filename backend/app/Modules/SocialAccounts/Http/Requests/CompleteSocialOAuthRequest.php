<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class CompleteSocialOAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'state' => ['required', 'string', 'min:32', 'max:256'],
            'code' => ['required_without:error', 'nullable', 'string', 'max:4096'],
            'error' => ['sometimes', 'string', 'max:100'],
            'error_description' => ['sometimes', 'string', 'max:500'],
        ];
    }

    public function platform(): SocialPlatform
    {
        $platform = SocialPlatform::tryFrom((string) $this->route('platform'));

        if ($platform === null) {
            throw ValidationException::withMessages(['platform' => ['The selected platform is invalid.']]);
        }

        return $platform;
    }

    public function state(): string
    {
        return (string) $this->validated('state');
    }

    public function code(): ?string
    {
        $code = $this->validated('code');

        return is_string($code) && $code !== '' ? $code : null;
    }

    public function providerError(): ?string
    {
        $error = $this->validated('error');

        return is_string($error) && $error !== '' ? $error : null;
    }

    public function expectedWorkspaceId(): ?string
    {
        $workspace = $this->route('workspace');

        if (is_object($workspace) && property_exists($workspace, 'id')) {
            return (string) $workspace->id;
        }

        return is_string($workspace) && $workspace !== '' ? $workspace : null;
    }
}
