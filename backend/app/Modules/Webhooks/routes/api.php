<?php

use App\Modules\Webhooks\Http\Controllers\WebhookController;
use App\Modules\Webhooks\Http\Controllers\WebhookDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/workspaces/{workspace}')->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])->name('api.v1.workspaces.')->group(function (): void {
    Route::get('/webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
    Route::post('/webhooks', [WebhookController::class, 'store'])->name('webhooks.store');
    Route::match(['put', 'patch'], '/webhooks/{webhook}', [WebhookController::class, 'update'])->whereUuid('webhook')->name('webhooks.update');
    Route::delete('/webhooks/{webhook}', [WebhookController::class, 'destroy'])->whereUuid('webhook')->name('webhooks.destroy');
    Route::get('/webhooks/{webhook}/deliveries', [WebhookDeliveryController::class, 'index'])->whereUuid('webhook')->name('webhooks.deliveries.index');
    Route::post('/webhooks/{webhook}/deliveries/{delivery}/redeliver', [WebhookDeliveryController::class, 'redeliver'])->whereUuid(['webhook', 'delivery'])->name('webhooks.deliveries.redeliver');
});

Route::prefix('api/v1')->name('api.v1.')->group(function (): void {
    $read = ['api', 'api.key', 'api.scope:webhooks:read', 'subscribed'];
    $write = ['api', 'api.key', 'api.scope:webhooks:write', 'subscribed'];

    Route::get('/webhooks', [WebhookController::class, 'index'])->middleware($read)->name('webhooks.index');
    Route::post('/webhooks', [WebhookController::class, 'store'])->middleware($write)->name('webhooks.store');
    Route::match(['put', 'patch'], '/webhooks/{webhook}', [WebhookController::class, 'update'])->whereUuid('webhook')->middleware($write)->name('webhooks.update');
    Route::delete('/webhooks/{webhook}', [WebhookController::class, 'destroy'])->whereUuid('webhook')->middleware($write)->name('webhooks.destroy');
    Route::get('/webhooks/{webhook}/deliveries', [WebhookDeliveryController::class, 'index'])->whereUuid('webhook')->middleware($read)->name('webhooks.deliveries.index');
    Route::post('/webhooks/{webhook}/deliveries/{delivery}/redeliver', [WebhookDeliveryController::class, 'redeliver'])->whereUuid(['webhook', 'delivery'])->middleware($write)->name('webhooks.deliveries.redeliver');
});
