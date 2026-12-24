<?php

use App\Modules\Workspaces\Http\Controllers\WorkspaceController;
use App\Modules\Workspaces\Http\Controllers\WorkspaceInvitationController;
use App\Modules\Workspaces\Http\Controllers\WorkspaceMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum'])->name('api.v1.')->group(function (): void {
    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/invitations/accept', [WorkspaceInvitationController::class, 'accept'])->name('invitations.accept');
    Route::get('/invitations/{token}', [WorkspaceInvitationController::class, 'preview'])
        ->where('token', '[A-Za-z0-9_-]{8,128}')->middleware('throttle:30,1')->name('invitations.preview');

    Route::prefix('workspaces/{workspace}')->middleware(['workspace', 'subscribed'])->scopeBindings()->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::patch('/', [WorkspaceController::class, 'update'])->name('workspaces.update');
        // Deleting your own data never requires a subscription.
        Route::delete('/', [WorkspaceController::class, 'destroy'])->withoutMiddleware('subscribed')->name('workspaces.destroy');
        Route::get('/team', [WorkspaceController::class, 'team'])->name('workspaces.team');
        Route::post('/invitations', [WorkspaceInvitationController::class, 'store'])->middleware('throttle:invitation-emails')->name('invitations.store');
        Route::post('/invitations/{invitation}/cancel', [WorkspaceInvitationController::class, 'cancel'])->name('invitations.cancel');
        Route::post('/invitations/{invitation}/reissue', [WorkspaceInvitationController::class, 'reissue'])->middleware('throttle:invitation-emails')->name('invitations.reissue');
        Route::patch('/members/{member}', [WorkspaceMemberController::class, 'update'])->name('members.update');
        Route::delete('/members/{member}', [WorkspaceMemberController::class, 'destroy'])->name('members.destroy');
        Route::post('/members/{member}/transfer-ownership', [WorkspaceMemberController::class, 'transfer'])->name('members.transfer');
    });
});
