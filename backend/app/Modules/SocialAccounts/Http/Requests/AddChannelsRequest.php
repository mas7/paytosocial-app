<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The browser sends only the platform and the ids that were ticked. Names,
 * tokens or any other key are refused: the server takes everything else
 * from the provider.
 */
class AddChannelsRequest extends ConnectionRequest
{
    private const ACCEPTED_KEYS = ['platform', 'external_ids'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', Rule::in($this->yieldedPlatforms())],
            'external_ids' => ['required', 'array', 'min:1', 'max:50'],
            'external_ids.*' => ['required', 'string', 'max:255', 'distinct'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_diff(array_keys((array) $this->post()), self::ACCEPTED_KEYS) as $key) {
                $validator->errors()->add((string) $key, 'This field is not accepted.');
            }
        });
    }

    public function platform(): SocialPlatform
    {
        return SocialPlatform::from((string) $this->validated('platform'));
    }

    /** @return list<string> */
    public function externalIds(): array
    {
        return array_values(array_map('strval', (array) $this->validated('external_ids')));
    }
}
