<?php

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/** Marks one of the user's own notifications read; other users' notifications are not found. */
class MarkNotificationRead
{
    public function execute(User $user, string $notificationId): DatabaseNotification
    {
        $notification = $user->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        $notification->markAsRead();

        return $notification;
    }
}
