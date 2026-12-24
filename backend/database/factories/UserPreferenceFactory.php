<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserPreference> */
class UserPreferenceFactory extends Factory
{
    protected $model = UserPreference::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'timezone' => 'UTC',
            'date_format' => 'MM/DD/YYYY',
            'email_notifications' => true,
            'post_reminders' => true,
            'weekly_reports' => false,
        ];
    }
}
