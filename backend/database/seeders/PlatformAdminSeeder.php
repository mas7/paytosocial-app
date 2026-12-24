<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $settings = config('paytosocial.platform_admin');
        $password = is_array($settings) ? ($settings['password'] ?? null) : null;

        if (! is_string($password) || trim($password) === '') {
            if (config('app.env') === 'production') {
                throw new RuntimeException('PLATFORM_ADMIN_PASSWORD is required in production.');
            }

            return;
        }

        $settings['name'] = is_string($settings['name'] ?? null) ? trim($settings['name']) : $settings['name'] ?? null;
        $settings['email'] = is_string($settings['email'] ?? null) ? Str::lower(trim($settings['email'])) : $settings['email'] ?? null;
        $validated = Validator::make($settings, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ])->validate();
        $admin = User::updateOrCreate(
            ['email' => $validated['email']],
            [
                'name' => $validated['name'],
                'password' => $validated['password'],
            ],
        );
        $admin->forceFill(['email_verified_at' => now()])->saveOrFail();
        $admin->syncRoles([InternalRole::SuperAdmin]);
    }
}
