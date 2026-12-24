<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Exceptions\EmailVerificationRequired;
use App\Modules\Billing\Exceptions\SubscriptionRequired;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Queries\WorkspaceOwner;

/**
 * The single product-access decision. An account has access while its one
 * 30-day generic trial runs or while its "default" Cashier subscription is
 * valid (active, trialing, or in a cancellation grace period). Workspace
 * access always follows the workspace owner, so invited members never pay.
 */
class SubscriptionAccess
{
    public function __construct(private WorkspaceOwner $workspaceOwner) {}

    public function hasAccess(User $user): bool
    {
        return $user->subscribed('default') || $user->onGenericTrial();
    }

    public function hasWorkspaceAccess(Workspace $workspace): bool
    {
        $owner = $this->workspaceOwner->execute($workspace);

        return $owner !== null && $this->hasAccess($owner);
    }

    public function ensureAccess(User $user): void
    {
        if (! $this->hasAccess($user)) {
            throw new SubscriptionRequired;
        }
    }

    public function ensureWorkspaceAccess(Workspace $workspace): void
    {
        if (! $this->hasWorkspaceAccess($workspace)) {
            throw new SubscriptionRequired;
        }
    }

    /**
     * Connecting accounts and publishing reach real social platforms. A no-card
     * trial also needs a verified owner email so throwaway accounts cannot post.
     */
    public function ensureCanReachPlatforms(Workspace $workspace): void
    {
        match ($this->blockedReason($workspace)) {
            'subscription_required' => throw new SubscriptionRequired,
            'email_verification_required' => throw new EmailVerificationRequired,
            default => null,
        };
    }

    /** Why the workspace cannot connect accounts or publish right now, or null when it can. */
    public function blockedReason(Workspace $workspace): ?string
    {
        $owner = $this->workspaceOwner->execute($workspace);

        if ($owner === null || ! $this->hasAccess($owner)) {
            return 'subscription_required';
        }

        return $this->reliesOnUnverifiedTrial($owner) ? 'email_verification_required' : null;
    }

    private function reliesOnUnverifiedTrial(User $owner): bool
    {
        return ! $owner->subscribed('default') && ! $owner->hasVerifiedEmail();
    }
}
