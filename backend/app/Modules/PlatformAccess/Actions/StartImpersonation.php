<?php

namespace App\Modules\PlatformAccess\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;

/**
 * Records in the internal audit log that a platform admin is starting to
 * impersonate a customer (event "started"). It changes no other state: the
 * controller switches the session to the customer afterwards.
 */
class StartImpersonation
{
    public function __construct(private RecordInternalAudit $recordAudit) {}

    public function execute(User $admin, User $customer, ?string $requestId): void
    {
        $this->recordAudit->execute(
            actor: $admin,
            capability: InternalPermission::PlatformUsersImpersonate,
            targetType: 'user',
            targetId: $customer->id,
            requestId: $requestId,
            after: ['event' => 'started'],
        );
    }
}
