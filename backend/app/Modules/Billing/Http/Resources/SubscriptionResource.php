<?php

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The user's plan state. Renewal dates and invoices stay in Stripe's portal,
 * so rendering this never calls the Stripe API.
 *
 * @mixin User
 */
class SubscriptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $subscription = $this->subscription('default');

        return [
            'status' => $this->status(),
            'trial_ends_at' => $this->trial_ends_at?->toIso8601String(),
            'on_trial' => $this->onGenericTrial() || ($subscription?->onTrial() ?? false),
            'price_cents' => (int) config('paytosocial.billing.price_cents'),
            'currency' => config('paytosocial.billing.currency'),
            'interval' => config('paytosocial.billing.interval'),
            'ends_at' => $subscription?->ends_at?->toIso8601String(),
            'on_grace_period' => $subscription?->onGracePeriod() ?? false,
            'can_manage' => $this->hasStripeId(),
        ];
    }

    /** Stripe's status once a subscription exists; otherwise the generic trial state. */
    private function status(): string
    {
        $subscription = $this->subscription('default');

        if ($subscription !== null) {
            return $subscription->stripe_status;
        }

        if ($this->onGenericTrial()) {
            return 'trialing';
        }

        return $this->trial_ends_at !== null ? 'trial_expired' : 'none';
    }
}
