<?php

namespace App\Modules\Webhooks;

use App\Modules\Publishing\Events\PostCreated;
use App\Modules\Publishing\Events\PostDeleted;
use App\Modules\Publishing\Events\PostPublished;
use App\Modules\Publishing\Events\PostPublishFailed;
use App\Modules\Publishing\Events\PostPublishing;
use App\Modules\Publishing\Events\PostScheduled;
use App\Modules\SocialAccounts\Events\ChannelAdded;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use App\Modules\Webhooks\Contracts\ResolvesHostnames;
use App\Modules\Webhooks\Listeners\QueueWebhookDeliveries;
use App\Modules\Webhooks\Support\DnsHostResolver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class WebhooksServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ResolvesHostnames::class, DnsHostResolver::class);
    }

    public function boot(): void
    {
        Event::listen([
            PostCreated::class,
            PostScheduled::class,
            PostDeleted::class,
            PostPublishing::class,
            PostPublished::class,
            PostPublishFailed::class,
            ChannelAdded::class,
            ChannelRemoved::class,
            ConnectionNeedsReconnect::class,
        ], QueueWebhookDeliveries::class);

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }
}
