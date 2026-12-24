<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Exceptions\AlreadySubscribed;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Cashier;
use LogicException;

/**
 * Starts, or resumes, the Stripe Checkout for the single $49/month plan and
 * returns its hosted URL.
 *
 * It locks the user row so parallel requests share one open session, verifies
 * that the configured Stripe price really is the $49 USD monthly plan, keeps
 * any remaining free-trial days by ending the Stripe trial when the generic
 * trial ends, and records the pending session on the user.
 */
class CreateSubscriptionCheckout
{
    public function execute(User $user, string $successUrl, string $cancelUrl): string
    {
        return DB::transaction(function () use ($user, $successUrl, $cancelUrl): string {
            $user = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->subscribed('default')) {
                throw new AlreadySubscribed;
            }

            $openSessionUrl = $this->openPendingSessionUrl($user);

            if ($openSessionUrl !== null) {
                return $openSessionUrl;
            }

            $priceId = $this->verifiedPlanPriceId();

            $subscription = $user->newSubscription('default', $priceId);

            if ($user->onGenericTrial()) {
                $subscription->trialUntil($user->trial_ends_at);
            } else {
                $subscription->skipTrial();
            }

            $session = $subscription
                ->checkout(['success_url' => $successUrl, 'cancel_url' => $cancelUrl])
                ->asStripeCheckoutSession();

            $user->forceFill([
                'subscription_checkout_id' => $session->id,
                'subscription_checkout_expires_at' => Carbon::createFromTimestamp($session->expires_at),
            ])->save();

            return $session->url;
        });
    }

    private function openPendingSessionUrl(User $user): ?string
    {
        if (! $this->hasUnexpiredPendingSession($user)) {
            return null;
        }

        $session = Cashier::stripe()->checkout->sessions->retrieve($user->subscription_checkout_id);

        return $session->status === 'open' ? $session->url : null;
    }

    private function hasUnexpiredPendingSession(User $user): bool
    {
        return $user->subscription_checkout_id !== null
            && $user->subscription_checkout_expires_at?->isFuture() === true;
    }

    /**
     * The price ID comes only from server configuration. It must be an active,
     * recurring, monthly 4,900-cent USD price, or no Checkout is created.
     */
    private function verifiedPlanPriceId(): string
    {
        $priceId = (string) config('paytosocial.billing.price_id');

        Cache::remember("billing:verified-price:{$priceId}", now()->addHour(), function () use ($priceId): bool {
            $price = Cashier::stripe()->prices->retrieve($priceId);

            if (! $this->isPlanPrice($price->toArray())) {
                throw new LogicException("Stripe price {$priceId} is not the active \$49 USD monthly plan.");
            }

            return true;
        });

        return $priceId;
    }

    /** @param array<string, mixed> $price */
    private function isPlanPrice(array $price): bool
    {
        return ($price['active'] ?? false) === true
            && ($price['unit_amount'] ?? null) === (int) config('paytosocial.billing.price_cents')
            && ($price['currency'] ?? null) === config('paytosocial.billing.currency')
            && ($price['recurring']['interval'] ?? null) === config('paytosocial.billing.interval')
            && ($price['recurring']['interval_count'] ?? null) === 1;
    }
}
