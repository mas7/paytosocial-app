<?php

use App\Modules\DeveloperPlatform\Http\Controllers\ApiKeyController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/workspaces/{workspace}')->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])->name('api.v1.')->group(function (): void {
    Route::get('/api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
    Route::post('/api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
    Route::post('/api-keys/{apiKey}/revoke', [ApiKeyController::class, 'revoke'])->whereUuid('apiKey')->name('api-keys.revoke');
});
