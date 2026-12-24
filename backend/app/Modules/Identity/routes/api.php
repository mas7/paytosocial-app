<?php

use App\Modules\Identity\Http\Controllers\CurrentUserController;
use App\Modules\Identity\Http\Controllers\PreferenceController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum'])->group(function (): void {
    Route::get('/me', [CurrentUserController::class, 'show'])->name('api.v1.me.show');
    Route::get('/me/preferences', [PreferenceController::class, 'show'])->name('api.v1.me.preferences.show');
    Route::patch('/me/preferences', [PreferenceController::class, 'update'])->name('api.v1.me.preferences.update');
    Route::delete('/me', [CurrentUserController::class, 'destroy'])->middleware('not-impersonating')->name('api.v1.me.destroy');
    // Readable without a subscription; a few exports an hour are plenty.
    Route::get('/me/export', [CurrentUserController::class, 'export'])->middleware('throttle:5,60')->name('api.v1.me.export');
});
