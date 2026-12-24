<?php

use App\Modules\Assistant\Http\Controllers\AssistantController;
use Illuminate\Support\Facades\Route;

// The workspace always comes from the URL; the workspace middleware checks membership.
Route::prefix('api/v1/workspaces/{workspace}/assistant')->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])->name('api.v1.workspaces.assistant.')->group(function (): void {
    Route::post('/messages', [AssistantController::class, 'send'])->name('messages.store');
    Route::post('/rewrite', [AssistantController::class, 'rewrite'])->name('rewrite');
    Route::get('/conversations', [AssistantController::class, 'conversations'])->name('conversations.index');
    Route::get('/conversations/{conversation}', [AssistantController::class, 'conversation'])->whereUuid('conversation')->name('conversations.show');
    Route::delete('/conversations/{conversation}', [AssistantController::class, 'clear'])->whereUuid('conversation')->name('conversations.destroy');
    Route::post('/proposals/{proposal}/confirm', [AssistantController::class, 'confirm'])->whereUuid('proposal')->name('proposals.confirm');
    Route::post('/proposals/{proposal}/discard', [AssistantController::class, 'discard'])->whereUuid('proposal')->name('proposals.discard');
});
