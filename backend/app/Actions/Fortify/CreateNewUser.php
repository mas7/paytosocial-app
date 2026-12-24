<?php

namespace App\Actions\Fortify;

use App\Modules\Identity\Actions\RegisterUser;
use App\Modules\Identity\Data\UserData;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(private RegisterUser $registerUser) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $input['email'] = Str::lower(trim((string) ($input['email'] ?? '')));
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'image' => ['nullable', 'url:http,https', 'max:2048'],
            'password' => $this->passwordRules(),
        ])->validate();

        return $this->registerUser->execute(
            new UserData($validated['name'], $validated['email'], $validated['image'] ?? null),
            $validated['password'],
        );
    }
}
