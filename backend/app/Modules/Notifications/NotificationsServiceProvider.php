<?php

namespace App\Modules\Notifications;

use App\Modules\Notifications\Listeners\SendConnectionNeedsReconnectNotification;
use App\Modules\Notifications\Listeners\SendPostPublishFailedNotification;
use App\Modules\Publishing\Events\PostPublished;
use App\Modules\Publishing\Events\PostPublishFailed;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class NotificationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen([PostPublished::class, PostPublishFailed::class], SendPostPublishFailedNotification::class);
        Event::listen(ConnectionNeedsReconnect::class, SendConnectionNeedsReconnectNotification::class);

        RateLimiter::for('contact', fn (Request $request): Limit => Limit::perMinutes(10, 5)->by((string) $request->ip()));

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }
}
