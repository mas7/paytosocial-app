<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Identity\Models\User;
use Laravel\Cashier\Events\WebhookHandled;

/**
 * Once Stripe reports the subscription, the user's pending Checkout session is
 * finished, so its coordination fields are cleared and a later Checkout
 * request starts fresh instead of resuming it.
 */
class ClearPendingSubscriptionCheckout
{
    private const SUBSCRIPTION_EVENTS = ['customer.subscription.created', 'customer.subscription.updated'];

    public function handle(WebhookHandled $event): void
    {
        if (! in_array($event->payload['type'] ?? null, self::SUBSCRIPTION_EVENTS, true)) {
            return;
        }

        $user = User::query()
            ->where('stripe_id', $event->payload['data']['object']['customer'] ?? null)
            ->first();

        if ($user === null || $user->subscription_checkout_id === null) {
            return;
        }

        $user->forceFill([
            'subscription_checkout_id' => null,
            'subscription_checkout_expires_at' => null,
        ])->save();
    }
}
