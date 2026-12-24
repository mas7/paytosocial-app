<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPreference;

class UpdatePreferences
{
    /** @param array<string, bool|string> $values */
    public function execute(User $user, array $values): UserPreference
    {
        return UserPreference::updateOrCreate(['user_id' => $user->id], $values)->refresh();
    }
}
