<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Validation\Rule;

/** The pick screen asks for one platform the login can yield, such as instagram on a Facebook login. */
class ListDestinationsRequest extends ConnectionRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', Rule::in($this->yieldedPlatforms())],
        ];
    }

    public function platform(): SocialPlatform
    {
        return SocialPlatform::from((string) $this->validated('platform'));
    }
}
