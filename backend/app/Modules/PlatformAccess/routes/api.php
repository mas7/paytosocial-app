<?php

use App\Modules\PlatformAccess\Http\Controllers\ImpersonationController;
use App\Modules\PlatformAccess\Http\Controllers\OperationsController;
use App\Modules\PlatformAccess\Http\Controllers\PlatformUserController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/admin')->middleware(['api', 'auth:sanctum'])->name('api.v1.admin.')->group(function (): void {
    Route::get('/users', [PlatformUserController::class, 'index'])->name('users.index');
    Route::post('/users/{user}/impersonate', [ImpersonationController::class, 'store'])->name('users.impersonate');
    Route::delete('/impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.stop');
    Route::post('/operations/probe', [OperationsController::class, 'probe'])->name('operations.probe');
});
