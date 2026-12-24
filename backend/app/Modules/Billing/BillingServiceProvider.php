<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Listeners\ClearPendingSubscriptionCheckout;
use App\Modules\Billing\Listeners\NotifySubscriptionPaymentActionRequired;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookHandled;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The webhook route is re-registered in routes/webhooks.php with extra
        // safeguards; Cashier's hosted payment page is not used.
        Cashier::ignoreRoutes();
    }

    public function boot(): void
    {
        Cashier::useCustomerModel(User::class);

        Event::listen(WebhookHandled::class, ClearPendingSubscriptionCheckout::class);
        Event::listen(WebhookHandled::class, NotifySubscriptionPaymentActionRequired::class);

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        $this->loadRoutesFrom(__DIR__.'/routes/webhooks.php');
    }
}
