<?php

namespace App\Modules\SocialAccounts\Jobs;

use App\Modules\SocialAccounts\Actions\SyncConnectionChannels;
use App\Modules\SocialAccounts\Models\SocialConnection;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The daily re-sync of one login's channels, on every platform it has
 * channels on. A login removed since it was queued is skipped. Provider
 * errors leave the channels as they are and are reported, not retried: the
 * next day's sync tries again.
 */
class SyncConnectionChannelsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    public function __construct(public readonly string $connectionId)
    {
        $this->onQueue('tokens');
    }

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    public function handle(SyncConnectionChannels $sync): void
    {
        $connection = SocialConnection::query()->find($this->connectionId);

        if ($connection === null) {
            return;
        }

        $sync->execute($connection, $sync->platformsWithChannels($connection));
    }
}
