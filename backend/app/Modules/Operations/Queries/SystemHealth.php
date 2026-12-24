<?php

namespace App\Modules\Operations\Queries;

use App\Modules\Operations\Support\HorizonStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

/**
 * A read-only health report: database, cache, Horizon, the scheduler
 * heartbeat, queue backlogs, and failed jobs. The status is "ok" only when
 * the database and cache answer, Horizon is running, and the scheduler ran
 * in the last three minutes.
 */
class SystemHealth
{
    public const HEARTBEAT_KEY = 'operations:scheduler-heartbeat';

    private const QUEUES = ['publishing', 'webhooks', 'tokens', 'notifications', 'default'];

    public function __construct(private HorizonStatus $horizon) {}

    /** @return array{status: string, checks: array<string, mixed>} */
    public function execute(): array
    {
        $checks = [
            'database' => $this->database(),
            'cache' => $this->cache(),
            'horizon' => ['status' => $this->horizon->current()],
            'scheduler' => $this->scheduler(),
            'queues' => $this->queues(),
            'failed_jobs' => ['count' => DB::table('failed_jobs')->count()],
        ];

        return ['status' => $this->isHealthy($checks) ? 'ok' : 'degraded', 'checks' => $checks];
    }

    /** @param array<string, mixed> $checks */
    private function isHealthy(array $checks): bool
    {
        return $checks['database']['ok']
            && $checks['cache']['ok']
            && $checks['scheduler']['ok']
            && $checks['horizon']['status'] === 'running';
    }

    /** @return array{ok: bool} */
    private function database(): array
    {
        try {
            DB::select('select 1');

            return ['ok' => true];
        } catch (Throwable) {
            return ['ok' => false];
        }
    }

    /** @return array{ok: bool} */
    private function cache(): array
    {
        $key = 'operations:health:'.Str::random(8);

        try {
            Cache::put($key, true, 10);
            $ok = Cache::pull($key) === true;
        } catch (Throwable) {
            $ok = false;
        }

        return ['ok' => $ok];
    }

    /** @return array{ok: bool, last_run_at: string|null} */
    private function scheduler(): array
    {
        $lastRun = Cache::get(self::HEARTBEAT_KEY);
        $ok = is_string($lastRun) && CarbonImmutable::parse($lastRun)->gte(now()->subMinutes(3));

        return ['ok' => $ok, 'last_run_at' => is_string($lastRun) ? $lastRun : null];
    }

    /** @return array<string, array{size: int|null}> */
    private function queues(): array
    {
        return collect(self::QUEUES)->mapWithKeys(function (string $queue): array {
            try {
                return [$queue => ['size' => Queue::size($queue)]];
            } catch (Throwable) {
                return [$queue => ['size' => null]];
            }
        })->all();
    }
}
