<?php

namespace App\Modules\Assistant\Support;

use App\Exceptions\DomainException;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Daily message limits per user and per workspace, reset at midnight UTC.
 * Counters live in the cache; if the cache fails, the error propagates and
 * the message is refused (fail closed).
 */
class AssistantUsage
{
    public function consume(User $actor, Workspace $workspace): void
    {
        $day = now()->utc()->format('Y-m-d');
        $limits = [
            "assistant:user:{$actor->id}:{$day}" => (int) config('paytosocial.assistant.daily_user_limit'),
            "assistant:workspace:{$workspace->id}:{$day}" => (int) config('paytosocial.assistant.daily_workspace_limit'),
        ];

        foreach ($limits as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw new DomainException('The assistant daily message limit has been reached. It resets at midnight UTC.', 'rate_limit_error', 'ASSISTANT_DAILY_LIMIT', 429);
            }
        }

        $secondsLeftToday = (int) now()->utc()->diffInSeconds(now()->utc()->endOfDay()) + 1;

        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, $secondsLeftToday);
        }
    }
}
