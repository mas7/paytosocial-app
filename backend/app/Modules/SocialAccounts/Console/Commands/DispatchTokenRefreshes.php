<?php

namespace App\Modules\SocialAccounts\Console\Commands;

use App\Modules\SocialAccounts\Actions\QueueTokenRefreshes;
use Illuminate\Console\Command;

class DispatchTokenRefreshes extends Command
{
    protected $signature = 'social-accounts:dispatch-token-refreshes';

    protected $description = 'Queue token refreshes for logins whose tokens expire soon';

    public function handle(QueueTokenRefreshes $queueTokenRefreshes): int
    {
        $this->info("Queued {$queueTokenRefreshes->execute()} token refreshes.");

        return self::SUCCESS;
    }
}
