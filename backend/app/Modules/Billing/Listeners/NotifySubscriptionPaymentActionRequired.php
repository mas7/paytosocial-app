<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\SubscriptionPaymentActionRequiredNotification;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Events\WebhookHandled;

/**
 * Emails the subscriber when a renewal needs their confirmation (for example
 * 3-D Secure), linking to Stripe's hosted invoice page. Stripe may deliver the
 * same event more than once; each event sends at most one email.
 */
class NotifySubscriptionPaymentActionRequired
{
    public function handle(WebhookHandled $event): void
    {
        $payload = $event->payload;

        if (($payload['type'] ?? null) !== 'invoice.payment_action_required') {
            return;
        }

        $invoice = $payload['data']['object'];

        if ($this->isOnSessionCheckout($invoice) || ! is_string($invoice['hosted_invoice_url'] ?? null)) {
            return;
        }

        $user = User::query()
            ->where('stripe_id', $invoice['customer'] ?? null)
            ->first();

        if ($user === null || ! $this->isFirstDelivery($payload['id'])) {
            return;
        }

        $user->notify(new SubscriptionPaymentActionRequiredNotification($invoice['hosted_invoice_url']));
    }

    /**
     * The customer is still in Checkout and confirms the payment there.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function isOnSessionCheckout(array $invoice): bool
    {
        return (bool) ($invoice['metadata']['is_on_session_checkout']
            ?? $invoice['parent']['subscription_details']['metadata']['is_on_session_checkout']
            ?? false);
    }

    private function isFirstDelivery(string $eventId): bool
    {
        return Cache::add("stripe-webhook:payment-action:{$eventId}", true, now()->addDays(3));
    }
}
