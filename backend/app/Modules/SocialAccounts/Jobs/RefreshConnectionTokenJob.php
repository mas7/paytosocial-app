<?php

namespace App\Modules\SocialAccounts\Jobs;

use App\Exceptions\DomainException;
use App\Modules\SocialAccounts\Actions\QueueTokenRefreshes;
use App\Modules\SocialAccounts\Actions\RefreshConnectionToken;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Models\SocialConnection;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Refreshes one login's token ahead of expiry. Temporary platform errors
 * are retried with backoff and leave the login active; anything else (no
 * access, revoked authorization) ends the job, and the refresh action has
 * already recorded what the login needs.
 */
class RefreshConnectionTokenJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 900;

    public function __construct(public readonly string $connectionId)
    {
        $this->onQueue('tokens');
    }

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(RefreshConnectionToken $refresh): void
    {
        $connection = SocialConnection::query()
            ->with('workspace')
            ->find($this->connectionId);

        if ($connection === null) {
            return;
        }

        try {
            $refresh->execute($connection->workspace, $connection->id, QueueTokenRefreshes::REFRESH_WINDOW_MINUTES);
        } catch (TemporaryPlatformFailure|RateLimited $exception) {
            throw $exception;
        } catch (DomainException) {
            return;
        }
    }
}
