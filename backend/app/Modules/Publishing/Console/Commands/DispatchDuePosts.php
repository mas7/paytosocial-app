<?php

namespace App\Modules\Publishing\Console\Commands;

use App\Modules\Publishing\Actions\QueueDuePosts;
use Illuminate\Console\Command;

class DispatchDuePosts extends Command
{
    protected $signature = 'publishing:dispatch-due-posts';

    protected $description = 'Queue publishing jobs for scheduled posts that are due';

    public function handle(QueueDuePosts $queueDuePosts): int
    {
        $total = 0;

        do {
            $claimed = $queueDuePosts->execute();
            $total += $claimed;
        } while ($claimed === QueueDuePosts::BATCH_SIZE);

        $this->info("Queued {$total} due posts.");

        return self::SUCCESS;
    }
}
