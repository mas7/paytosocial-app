<?php

namespace App\Modules\PlatformAccess\Enums;

enum InternalPermission: string
{
    case PlatformUsersView = 'platform.users.view';
    case PlatformUsersImpersonate = 'platform.users.impersonate';
    case PlatformOperationsView = 'platform.operations.view';
    case PlatformOperationsRun = 'platform.operations.run';
    case PlatformBillingView = 'platform.billing.view';
    case PlatformSettingsManage = 'platform.settings.manage';
}
