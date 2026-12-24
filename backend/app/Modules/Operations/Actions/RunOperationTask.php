<?php

namespace App\Modules\Operations\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Operations\Enums\OperationTask;
use App\Modules\PlatformAccess\Actions\RecordInternalAudit;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use Illuminate\Support\Facades\Artisan;

/** Runs one listed scheduled task now, and audits who ran it and the exit code. */
class RunOperationTask
{
    public function __construct(private RecordInternalAudit $audit) {}

    /** @return array{task: string, exit_code: int, output: string} */
    public function execute(User $actor, OperationTask $task, ?string $requestId): array
    {
        $exitCode = Artisan::call($task->command());
        $output = trim(Artisan::output());

        $this->audit->execute($actor, InternalPermission::PlatformOperationsRun, 'scheduled_task', $task->value, $requestId, [], ['exit_code' => $exitCode]);

        return ['task' => $task->value, 'exit_code' => $exitCode, 'output' => $output];
    }
}
