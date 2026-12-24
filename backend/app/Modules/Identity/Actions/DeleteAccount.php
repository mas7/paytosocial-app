<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Billing\Actions\CancelSubscriptionForAccountDeletion;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Actions\PrepareAccountDeletion;
use Illuminate\Support\Facades\DB;

/**
 * Deletes the account. Its subscription is cancelled in Stripe first so the
 * deleted user is never billed again, then the workspaces they own are deleted,
 * their other memberships removed and the user row deleted in one transaction.
 */
class DeleteAccount
{
    public function __construct(
        private PrepareAccountDeletion $prepareAccountDeletion,
        private CancelSubscriptionForAccountDeletion $cancelSubscription,
    ) {}

    public function execute(User $user): void
    {
        $this->cancelSubscription->execute($user);

        DB::transaction(function () use ($user): void {
            $this->prepareAccountDeletion->execute($user);
            $user->deleteOrFail();
        });
    }
}
