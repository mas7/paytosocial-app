<?php

use App\Modules\Billing\Http\Controllers\SubscriptionController;
use App\Modules\Billing\Http\Controllers\WorkspacePlanController;
use Illuminate\Support\Facades\Route;

// Billing stays reachable without a subscription so users can subscribe and manage it.
Route::prefix('api/v1/billing')->middleware(['api', 'auth:sanctum'])->name('api.v1.billing.')->group(function (): void {
    Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
    Route::post('/checkout', [SubscriptionController::class, 'checkout'])->middleware('not-impersonating')->name('checkout');
    Route::post('/portal', [SubscriptionController::class, 'portal'])->middleware('not-impersonating')->name('portal');
});

// Readable without a subscription, so members can see why publishing is paused.
Route::get('api/v1/workspaces/{workspace}/plan', [WorkspacePlanController::class, 'show'])
    ->middleware(['api', 'auth:sanctum', 'workspace'])
    ->name('api.v1.workspaces.plan');
