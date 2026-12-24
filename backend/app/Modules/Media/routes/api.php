<?php

use App\Modules\Media\Http\Controllers\MediaController;
use Illuminate\Support\Facades\Route;

Route::post('api/v1/media', [MediaController::class, 'store'])
    ->middleware(['api', 'api.key', 'api.scope:media:write', 'subscribed'])
    ->name('api.v1.media.store');

Route::post('api/v1/workspaces/{workspace}/media', [MediaController::class, 'storeForWorkspace'])
    ->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])
    ->name('api.v1.workspaces.media.store');
