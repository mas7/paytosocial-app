<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\UserData;
use App\Modules\Identity\Models\User;

class UpdateProfile
{
    public function execute(User $user, UserData $data): void
    {
        $emailChanged = $user->email !== $data->email;

        $user->forceFill([
            'name' => $data->name,
            'email' => $data->email,
            'image' => $data->image,
            'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
        ])->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }
    }
}
