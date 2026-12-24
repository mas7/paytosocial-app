<?php

use App\Modules\Notifications\Http\Controllers\ContactMessageController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/me')->middleware(['api', 'auth:sanctum'])->name('api.v1.me.')->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
});

Route::post('api/v1/contact', [ContactMessageController::class, 'store'])
    ->middleware(['api', 'throttle:contact'])->name('api.v1.contact.store');
