<?php

use App\Modules\Operations\Queries\SystemHealth;
use App\Modules\Webhooks\Models\WebhookDelivery;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('publishing:dispatch-due-posts')->everyMinute()->onOneServer()->withoutOverlapping();
Schedule::command('publishing:flag-stalled-targets')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('social-accounts:dispatch-token-refreshes')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('social-accounts:dispatch-channel-syncs')->daily()->onOneServer()->withoutOverlapping();
Schedule::command('billing:send-trial-reminders')->hourly()->onOneServer()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [WebhookDelivery::class]])->daily()->onOneServer();
Schedule::call(fn () => Cache::put(SystemHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addHour()))
    ->everyMinute()->name('operations:heartbeat')->onOneServer();
