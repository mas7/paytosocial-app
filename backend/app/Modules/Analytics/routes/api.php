<?php

use App\Modules\Analytics\Http\Controllers\AnalyticsController;
use App\Modules\Analytics\Http\Controllers\PostAnalyticsController;
use Illuminate\Support\Facades\Route;

Route::get('api/v1/workspaces/{workspace}/analytics', [AnalyticsController::class, 'show'])
    ->whereUuid('workspace')
    ->middleware(['api', 'api.key', 'api.scope:analytics:read', 'subscribed'])
    ->name('api.v1.workspaces.analytics');

Route::get('api/v1/posts/{post}/analytics', [PostAnalyticsController::class, 'show'])
    ->whereUuid('post')
    ->middleware(['api', 'api.key', 'api.scope:posts:read', 'subscribed'])
    ->name('api.v1.posts.analytics');

// The dashboard's charts, for signed-in members.
Route::get('api/v1/workspaces/{workspace}/analytics/outcomes', [AnalyticsController::class, 'outcomes'])
    ->whereUuid('workspace')
    ->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])
    ->name('api.v1.workspaces.analytics.outcomes');
