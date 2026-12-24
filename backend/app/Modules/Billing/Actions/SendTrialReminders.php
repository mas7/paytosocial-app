<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\TrialReminder;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\TrialEndingNotification;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sends each trial user the latest trial reminder that is due: seven days
 * before the trial ends, one day before, and when it has ended.
 *
 * Each user is claimed by moving users.trial_reminder forward in one
 * conditional update, so overlapping runs never send a reminder twice and a
 * late run skips reminders that are no longer useful. Subscribed users are
 * never reminded, and trials that ended over two days ago are left alone.
 * Returns the number of reminders sent.
 */
class SendTrialReminders
{
    public function execute(): int
    {
        $sent = 0;

        User::query()
            ->whereBetween('trial_ends_at', [now()->subDays(2), now()->addDays(7)])
            ->where(fn (Builder $query) => $query
                ->whereNull('trial_reminder')
                ->orWhere('trial_reminder', '!=', TrialReminder::Ended->value))
            ->lazyById()
            ->each(function (User $user) use (&$sent): void {
                $reminder = TrialReminder::dueFor($user->trial_ends_at);

                if ($reminder === null || $user->subscribed('default') || ! $this->claim($user, $reminder)) {
                    return;
                }

                $user->notify(new TrialEndingNotification($reminder));
                $sent++;
            });

        return $sent;
    }

    private function claim(User $user, TrialReminder $reminder): bool
    {
        return User::query()
            ->whereKey($user->id)
            ->where(fn (Builder $query) => $query
                ->whereNull('trial_reminder')
                ->orWhereIn('trial_reminder', $reminder->earlierValues()))
            ->update(['trial_reminder' => $reminder->value]) === 1;
    }
}
