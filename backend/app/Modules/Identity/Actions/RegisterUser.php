<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\UserData;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Actions\CreateWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Creates the account with its one 30-day, no-card free trial and the
 * default workspace it owns.
 */
class RegisterUser
{
    public function __construct(private CreateWorkspace $createWorkspace) {}

    public function execute(UserData $data, string $password): User
    {
        return DB::transaction(function () use ($data, $password): User {
            $user = new User([
                'name' => $data->name,
                'email' => $data->email,
                'image' => $data->image,
                'password' => Hash::make($password),
            ]);

            $user->trial_ends_at = now()->addDays((int) config('paytosocial.billing.trial_days'));

            $user->save();

            $this->createWorkspace->execute($user, 'My Workspace');

            return $user;
        });
    }
}
