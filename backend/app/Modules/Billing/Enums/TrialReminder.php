<?php

namespace App\Modules\Billing\Enums;

use Carbon\CarbonInterface;

/** The trial reminders, in the order they are sent. */
enum TrialReminder: string
{
    case SevenDays = '7_days';
    case OneDay = '1_day';
    case Ended = 'ended';

    /** The latest reminder due for a trial that ends at the given time, if any. */
    public static function dueFor(CarbonInterface $trialEndsAt): ?self
    {
        return match (true) {
            $trialEndsAt->lte(now()) => self::Ended,
            $trialEndsAt->lte(now()->addDay()) => self::OneDay,
            $trialEndsAt->lte(now()->addDays(7)) => self::SevenDays,
            default => null,
        };
    }

    /** @return list<string> the reminders sent before this one */
    public function earlierValues(): array
    {
        $cases = self::cases();

        return array_map(
            fn (self $reminder): string => $reminder->value,
            array_slice($cases, 0, (int) array_search($this, $cases, true)),
        );
    }
}
