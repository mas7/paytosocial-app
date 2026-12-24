<?php

use App\Modules\SocialAccounts\Enums\ChannelOptionName;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Http\Controllers\ChannelController;
use App\Modules\SocialAccounts\Http\Controllers\ConnectablePlatformController;
use App\Modules\SocialAccounts\Http\Controllers\ConnectionController;
use App\Modules\SocialAccounts\Http\Controllers\OAuthController;
use App\Modules\SocialAccounts\Http\Controllers\PlatformSwitchController;
use App\Modules\SocialAccounts\Http\Controllers\ThreadsCallbackController;
use Illuminate\Support\Facades\Route;

Route::get('api/v1/channels', [ChannelController::class, 'index'])
    ->middleware(['api', 'api.key', 'api.scope:accounts:read', 'subscribed'])
    ->name('api.v1.channels.index');

Route::prefix('api/v1/workspaces/{workspace}')->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])->name('api.v1.')->group(function (): void {
    Route::post('/social-accounts/oauth/{platform?}', [OAuthController::class, 'begin'])
        ->whereIn('platform', array_map(static fn (SocialPlatform $platform): string => $platform->value, SocialPlatform::cases()))
        ->name('social-accounts.oauth.begin');
    Route::get('/social-accounts/platforms', [ConnectablePlatformController::class, 'index'])->name('social-accounts.platforms');

    Route::get('/channels', [ChannelController::class, 'index'])->name('workspaces.channels.index');
    // Removing is cleanup, so it works without a subscription or trial.
    Route::delete('/channels/{channel}', [ChannelController::class, 'destroy'])
        ->whereUuid('channel')->withoutMiddleware('subscribed')->middleware('throttle:channel-removals')->name('workspaces.channels.destroy');
    // Dashboard only: the composer's pickers. Pinterest and TikTok lists are read from the provider live.
    Route::get('/channels/{channel}/options/{name}', [ChannelController::class, 'options'])
        ->whereUuid('channel')->whereIn('name', ChannelOptionName::values())->middleware('throttle:channel-options')->name('workspaces.channels.options');

    Route::get('/connections', [ConnectionController::class, 'index'])->name('workspaces.connections.index');
    // These call the network live inside the request and share the app's provider quota, so each user is throttled (limiters in ModuleServiceProvider).
    Route::get('/connections/{connection}/destinations', [ConnectionController::class, 'destinations'])
        ->whereUuid('connection')->middleware('throttle:channel-destinations')->name('workspaces.connections.destinations');
    Route::post('/connections/{connection}/channels', [ConnectionController::class, 'addChannels'])
        ->whereUuid('connection')->middleware('throttle:channel-destinations')->name('workspaces.connections.channels.store');
    Route::post('/connections/{connection}/refresh', [ConnectionController::class, 'refresh'])
        ->whereUuid('connection')->middleware('throttle:channel-refresh')->name('workspaces.connections.refresh');
    Route::delete('/connections/{connection}', [ConnectionController::class, 'destroy'])
        ->whereUuid('connection')->withoutMiddleware('subscribed')->middleware('throttle:channel-removals')->name('workspaces.connections.destroy');
});

Route::prefix('api/v1')->middleware('api')->group(function (): void {
    Route::get('/social-accounts/oauth/{platform}/callback', [OAuthController::class, 'callback'])
        ->name('api.v1.social-accounts.oauth.callback');
    // Meta's Threads app callbacks: signed with the Threads app secret, not a session.
    Route::middleware('throttle:60,1')->group(function (): void {
        Route::post('/social-accounts/threads/uninstall', [ThreadsCallbackController::class, 'uninstall'])
            ->name('api.v1.social-accounts.threads.uninstall');
        Route::post('/social-accounts/threads/data-deletion', [ThreadsCallbackController::class, 'dataDeletion'])
            ->name('api.v1.social-accounts.threads.data-deletion');
        Route::get('/social-accounts/threads/data-deletion/{code}', [ThreadsCallbackController::class, 'deletionStatus'])
            ->where('code', '[A-Z0-9]{8,32}')->name('api.v1.social-accounts.threads.data-deletion.status');
    });
    Route::get('/workspaces/{workspace}/social-accounts/oauth/{platform}/callback', [OAuthController::class, 'callback'])
        ->whereUuid('workspace')->name('api.v1.workspaces.social-accounts.oauth.callback');
});

Route::prefix('api/v1/admin/platforms')->middleware(['api', 'auth:sanctum'])->name('api.v1.admin.platforms.')->group(function (): void {
    Route::get('/', [PlatformSwitchController::class, 'index'])->name('index');
    Route::patch('/{platform}', [PlatformSwitchController::class, 'update'])
        ->whereIn('platform', array_map(static fn (SocialPlatform $platform): string => $platform->value, SocialPlatform::cases()))
        ->name('update');
});
