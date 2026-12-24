<?php

namespace App\Modules\Billing\Console\Commands;

use App\Modules\Billing\Actions\SendTrialReminders as SendTrialRemindersAction;
use Illuminate\Console\Command;

class SendTrialReminders extends Command
{
    protected $signature = 'billing:send-trial-reminders';

    protected $description = 'Remind trial users seven days and one day before their trial ends, and when it ends';

    public function handle(SendTrialRemindersAction $sendTrialReminders): int
    {
        $this->info("Sent {$sendTrialReminders->execute()} trial reminders.");

        return self::SUCCESS;
    }
}
