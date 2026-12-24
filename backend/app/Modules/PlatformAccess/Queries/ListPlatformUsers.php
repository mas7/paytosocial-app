<?php

namespace App\Modules\PlatformAccess\Queries;

use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListPlatformUsers
{
    /** @return LengthAwarePaginator<int, User> */
    public function execute(int $perPage): LengthAwarePaginator
    {
        return User::query()
            ->select(['id', 'name', 'email', 'image', 'email_verified_at', 'trial_ends_at', 'created_at'])
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
