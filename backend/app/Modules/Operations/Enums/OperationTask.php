<?php

namespace App\Modules\Operations\Enums;

/** The scheduled tasks staff may run on demand. Nothing outside this list can be run. */
enum OperationTask: string
{
    case DispatchDuePosts = 'dispatch-due-posts';
    case FlagStalledTargets = 'flag-stalled-targets';
    case DispatchTokenRefreshes = 'dispatch-token-refreshes';
    case SendTrialReminders = 'send-trial-reminders';

    public function command(): string
    {
        return match ($this) {
            self::DispatchDuePosts => 'publishing:dispatch-due-posts',
            self::FlagStalledTargets => 'publishing:flag-stalled-targets',
            self::DispatchTokenRefreshes => 'social-accounts:dispatch-token-refreshes',
            self::SendTrialReminders => 'billing:send-trial-reminders',
        };
    }
}
