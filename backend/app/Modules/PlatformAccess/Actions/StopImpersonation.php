<?php

namespace App\Modules\PlatformAccess\Actions;

use App\Exceptions\DomainException;
use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;

/**
 * Ends an impersonation: loads the platform admin behind the session and
 * records in the internal audit log that they stopped impersonating the
 * customer (event "stopped"). Returns the admin so the controller can sign
 * them back in, or null when the admin account no longer exists or its
 * password changed since impersonation started (nothing is audited then and
 * the admin must not be signed back in). Fails with NOT_IMPERSONATING (409)
 * when the session has no impersonator. The admin does not need to still hold
 * the impersonate permission: stopping only returns them to their own account.
 */
class StopImpersonation
{
    public function __construct(
        private RecordInternalAudit $recordAudit,
        private SessionImpersonator $impersonator,
    ) {}

    public function execute(?string $impersonatorId, ?string $fingerprint, User $customer, ?string $requestId): ?User
    {
        if ($impersonatorId === null) {
            throw new DomainException('This session is not impersonating a user.', 'conflict_error', 'NOT_IMPERSONATING', 409);
        }

        $admin = User::query()->find($impersonatorId);

        if ($admin === null || ! $this->impersonator->matches($admin, $fingerprint)) {
            return null;
        }

        $this->recordAudit->execute(
            actor: $admin,
            capability: InternalPermission::PlatformUsersImpersonate,
            targetType: 'user',
            targetId: $customer->id,
            requestId: $requestId,
            after: ['event' => 'stopped'],
        );

        return $admin;
    }
}
