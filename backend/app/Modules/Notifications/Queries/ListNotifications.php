<?php

namespace App\Modules\Notifications\Queries;

use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

class ListNotifications
{
    /** @return LengthAwarePaginator<int, DatabaseNotification> */
    public function execute(User $user, bool $unreadOnly, int $limit): LengthAwarePaginator
    {
        return $user->notifications()
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($limit);
    }
}
