<?php

namespace App\Modules\Operations\Queries;

use App\Logging\SensitiveDataRedactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The 50 most recent failed jobs: class, queue, time, and the first line of the error with secrets removed. Payloads are never returned. */
class ListFailedJobs
{
    public function __construct(private SensitiveDataRedactor $redactor) {}

    /** @return list<array{uuid: string, job: string|null, connection: string, queue: string, error: string, failed_at: string}> */
    public function execute(): array
    {
        return DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get(['uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn (object $job): array => [
                'uuid' => $job->uuid,
                'job' => json_decode($job->payload, true)['displayName'] ?? null,
                'connection' => $job->connection,
                'queue' => $job->queue,
                'error' => Str::limit($this->redactor->redactString(strtok((string) $job->exception, "\n") ?: ''), 300),
                'failed_at' => (string) $job->failed_at,
            ])
            ->all();
    }
}
