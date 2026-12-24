<?php

use App\Modules\Operations\Enums\OperationTask;
use App\Modules\Operations\Http\Controllers\OperationsController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/admin/operations')->middleware(['api', 'auth:sanctum'])->name('api.v1.admin.operations.')->group(function (): void {
    Route::get('/health', [OperationsController::class, 'health'])->name('health');
    Route::get('/failed-jobs', [OperationsController::class, 'failedJobs'])->name('failed-jobs.index');
    Route::post('/failed-jobs/{uuid}/retry', [OperationsController::class, 'retry'])->whereUuid('uuid')->name('failed-jobs.retry');
    Route::post('/tasks/{task}/run', [OperationsController::class, 'run'])
        ->whereIn('task', array_column(OperationTask::cases(), 'value'))
        ->name('tasks.run');
});
