<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Exceptions\BillingAccountMissing;
use App\Modules\Identity\Models\User;

/**
 * Returns a Stripe-hosted billing portal URL where the subscriber manages
 * payment methods, invoices, cancellation, and resumption. Users who never
 * started a Checkout have no Stripe customer and nothing to manage yet.
 */
class CreateBillingPortal
{
    public function execute(User $user, string $returnUrl): string
    {
        if (! $user->hasStripeId()) {
            throw new BillingAccountMissing;
        }

        return $user->billingPortalUrl($returnUrl);
    }
}
