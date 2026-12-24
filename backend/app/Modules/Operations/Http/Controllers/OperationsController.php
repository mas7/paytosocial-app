<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Operations\Actions\RetryFailedJob;
use App\Modules\Operations\Actions\RunOperationTask;
use App\Modules\Operations\Enums\OperationTask;
use App\Modules\Operations\Http\Requests\RunOperationsRequest;
use App\Modules\Operations\Http\Requests\ViewOperationsRequest;
use App\Modules\Operations\Queries\ListFailedJobs;
use App\Modules\Operations\Queries\SystemHealth;
use Illuminate\Http\JsonResponse;

class OperationsController extends Controller
{
    public function health(ViewOperationsRequest $request, SystemHealth $health): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => $health->execute()]);
    }

    public function failedJobs(ViewOperationsRequest $request, ListFailedJobs $failedJobs): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => ['failed_jobs' => $failedJobs->execute()]]);
    }

    public function retry(RunOperationsRequest $request, string $uuid, RetryFailedJob $retry): JsonResponse
    {
        $retry->execute($request->actor(), $uuid, $request->requestId());

        return ApiResponse::json($request, ['success' => true, 'data' => ['uuid' => $uuid, 'status' => 'queued']]);
    }

    public function run(RunOperationsRequest $request, string $task, RunOperationTask $run): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => $run->execute($request->actor(), OperationTask::from($task), $request->requestId())]);
    }
}
