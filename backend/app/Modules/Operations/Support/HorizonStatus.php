<?php

namespace App\Modules\Operations\Support;

use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/** Whether Horizon is running: running, paused, inactive (no supervisor), or unknown (Redis unreachable). */
class HorizonStatus
{
    public function current(): string
    {
        try {
            $masters = app(MasterSupervisorRepository::class)->all();
        } catch (Throwable) {
            return 'unknown';
        }

        if ($masters === []) {
            return 'inactive';
        }

        return collect($masters)->contains(fn (object $master): bool => ($master->status ?? null) === 'paused') ? 'paused' : 'running';
    }
}
