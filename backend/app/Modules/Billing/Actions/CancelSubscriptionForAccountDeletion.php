<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Identity\Models\User;

/**
 * Cancels the user's subscription in Stripe immediately so a deleted account
 * is never billed again. Called before the user row is deleted.
 */
class CancelSubscriptionForAccountDeletion
{
    public function execute(User $user): void
    {
        $subscription = $user->subscription('default');

        if ($subscription === null || $subscription->ended()) {
            return;
        }

        $subscription->cancelNow();
    }
}
