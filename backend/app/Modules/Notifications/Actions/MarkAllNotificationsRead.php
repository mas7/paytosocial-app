<?php

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Models\User;

/** Marks all of the user's unread notifications read. Returns how many changed. */
class MarkAllNotificationsRead
{
    public function execute(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => now()]);
    }
}
