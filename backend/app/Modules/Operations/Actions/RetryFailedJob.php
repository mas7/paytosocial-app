<?php

namespace App\Modules\Operations\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Actions\RecordInternalAudit;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;

/** Puts one failed job back on its queue with Laravel's queue:retry, and audits who did it. */
class RetryFailedJob
{
    public function __construct(private RecordInternalAudit $audit) {}

    public function execute(User $actor, string $uuid, ?string $requestId): void
    {
        if (app('queue.failer')->find($uuid) === null) {
            throw new ModelNotFoundException;
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        $this->audit->execute($actor, InternalPermission::PlatformOperationsRun, 'failed_job', $uuid, $requestId, [], ['action' => 'retry']);
    }
}
