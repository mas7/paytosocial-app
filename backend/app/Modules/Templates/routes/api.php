<?php

use App\Modules\Templates\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/workspaces/{workspace}')->middleware(['api', 'auth:sanctum', 'workspace', 'subscribed'])->name('api.v1.')->group(function (): void {
    Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
    Route::get('/templates/{template}', [TemplateController::class, 'show'])->whereUuid('template')->name('templates.show');
    Route::patch('/templates/{template}', [TemplateController::class, 'update'])->whereUuid('template')->name('templates.update');
    Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->whereUuid('template')->name('templates.destroy');
    Route::post('/templates/{template}/use', [TemplateController::class, 'useTemplate'])->whereUuid('template')->name('templates.use');
});
