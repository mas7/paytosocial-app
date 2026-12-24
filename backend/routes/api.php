<?php

use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function (Request $request) {
        try {
            DB::connection()->select('select 1');
            Redis::connection()->command('ping');

            return ApiResponse::json($request, [
                'status' => 'ok',
                'request_id' => $request->attributes->get('request_id'),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::json($request, [
                'status' => 'unavailable',
                'request_id' => $request->attributes->get('request_id'),
            ], 503);
        }
    })->name('api.v1.health');
});
