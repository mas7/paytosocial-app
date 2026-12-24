<?php

namespace App\Modules\Publishing\Console\Commands;

use App\Modules\Publishing\Actions\FlagStalledPublishingTargets;
use Illuminate\Console\Command;

class FlagStalledTargets extends Command
{
    protected $signature = 'publishing:flag-stalled-targets';

    protected $description = 'Hand publishing targets that stopped moving to a person to resolve';

    public function handle(FlagStalledPublishingTargets $flag): int
    {
        $this->info("Flagged {$flag->execute()} stalled targets.");

        return self::SUCCESS;
    }
}
