<?php

namespace App\Modules\Operations\Http\Requests;

use App\Modules\PlatformAccess\Enums\InternalPermission;

/** Changing state (retries, running tasks) needs the run permission, not just view. */
class RunOperationsRequest extends ViewOperationsRequest
{
    protected InternalPermission $permission = InternalPermission::PlatformOperationsRun;
}
