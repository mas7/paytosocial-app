<?php

namespace App\Actions\Fortify;

use App\Modules\Identity\Actions\UpdateProfile;
use App\Modules\Identity\Data\UserData;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    public function __construct(private UpdateProfile $updateProfile) {}

    /**
     * Validate and update the given user's profile information.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $input['email'] = Str::lower(trim((string) ($input['email'] ?? '')));
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'image' => ['nullable', 'url:http,https', 'max:2048'],
        ])->validateWithBag('updateProfileInformation');

        $this->updateProfile->execute($user, new UserData(
            $validated['name'],
            $validated['email'],
            array_key_exists('image', $validated) ? $validated['image'] : $user->image,
        ));
    }
}
