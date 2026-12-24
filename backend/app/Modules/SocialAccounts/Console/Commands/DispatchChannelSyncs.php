<?php

namespace App\Modules\SocialAccounts\Console\Commands;

use App\Modules\SocialAccounts\Actions\QueueChannelSyncs;
use Illuminate\Console\Command;

class DispatchChannelSyncs extends Command
{
    protected $signature = 'social-accounts:dispatch-channel-syncs';

    protected $description = 'Queue the daily re-sync of every active login\'s channels';

    public function handle(QueueChannelSyncs $queueChannelSyncs): int
    {
        $this->info("Queued {$queueChannelSyncs->execute()} channel syncs.");

        return self::SUCCESS;
    }
}
