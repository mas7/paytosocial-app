<?php

use App\Modules\Publishing\Http\Controllers\BatchController;
use App\Modules\Publishing\Http\Controllers\BulkPostController;
use App\Modules\Publishing\Http\Controllers\PostController;
use App\Modules\Publishing\Http\Controllers\PublishController;
use Illuminate\Support\Facades\Route;

Route::get('api/v1/posts', [PostController::class, 'indexApi'])
    ->middleware(['api', 'api.key', 'api.scope:posts:read', 'subscribed'])->name('api.v1.posts.index');
Route::post('api/v1/posts', [PostController::class, 'storeApi'])
    ->middleware(['api', 'api.key', 'api.scope:posts:write', 'subscribed', 'throttle:post-writes'])->name('api.v1.posts.store');
Route::get('api/v1/posts/{post}', [PostController::class, 'showApi'])
    ->whereUuid('post')->middleware(['api', 'api.key', 'api.scope:posts:read', 'subscribed'])->name('api.v1.posts.show');
Route::match(['put', 'patch'], 'api/v1/posts/{post}', [PostController::class, 'updateApi'])
    ->whereUuid('post')->middleware(['api', 'api.key', 'api.scope:posts:write', 'subscribed', 'throttle:post-writes'])->name('api.v1.posts.update');
Route::delete('api/v1/posts/{post}', [PostController::class, 'destroyApi'])
    ->whereUuid('post')->middleware(['api', 'api.key', 'api.scope:posts:write', 'subscribed'])->name('api.v1.posts.destroy');
Route::post('api/v1/posts/{post}/publish', [PublishController::class, 'publishApi'])
    ->whereUuid('post')->middleware(['api', 'api.key', 'api.scope:posts:write', 'subscribed'])->name('api.v1.posts.publish');
// Saving posts checks target options with the providers live (Pinterest boards, TikTok creator info), so writes are throttled per user or API key (limiter in ModuleServiceProvider).
Route::post('api/v1/batch', [BatchController::class, 'store'])
    ->middleware(['api', 'api.key', 'api.scope:posts:write', 'subscribed', 'throttle:post-writes'])->name('api.v1.batch.store');

Route::prefix('api/v1/workspaces/{workspace}')->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])->name('api.v1.')->group(function (): void {
    Route::get('/posts', [PostController::class, 'indexForWorkspace'])->name('workspaces.posts.index');
    Route::post('/posts', [PostController::class, 'storeForWorkspace'])->middleware('throttle:post-writes')->name('workspaces.posts.store');
    Route::post('/posts/bulk-update', [BulkPostController::class, 'update'])->name('workspaces.posts.bulk-update');
    Route::post('/posts/bulk-delete', [BulkPostController::class, 'destroy'])->name('workspaces.posts.bulk-delete');
    Route::get('/posts/{post}', [PostController::class, 'showForWorkspace'])->whereUuid('post')->name('workspaces.posts.show');
    Route::match(['put', 'patch'], '/posts/{post}', [PostController::class, 'updateForWorkspace'])->whereUuid('post')->middleware('throttle:post-writes')->name('workspaces.posts.update');
    Route::delete('/posts/{post}', [PostController::class, 'destroyForWorkspace'])->whereUuid('post')->name('workspaces.posts.destroy');
    Route::post('/posts/{post}/publish', [PublishController::class, 'publishForWorkspace'])->whereUuid('post')->name('workspaces.posts.publish');
    Route::post('/publishing-targets/{target}/resolve', [PublishController::class, 'resolve'])->whereUuid('target')->name('workspaces.publishing-targets.resolve');
    Route::get('/calendar', [PostController::class, 'calendar'])->name('workspaces.calendar');
    Route::get('/home', [PostController::class, 'home'])->name('workspaces.home');
});
