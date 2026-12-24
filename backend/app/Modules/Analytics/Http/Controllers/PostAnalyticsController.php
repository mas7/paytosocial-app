<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Analytics\Http\Requests\PostAnalyticsRequest;
use App\Modules\Analytics\Http\Resources\AnalyticsResource;
use App\Modules\Analytics\Queries\PostAnalytics;
use Illuminate\Http\JsonResponse;

class PostAnalyticsController extends Controller
{
    public function show(PostAnalyticsRequest $request, PostAnalytics $analytics): JsonResponse
    {
        return ApiResponse::json($request, [
            'success' => true,
            'data' => (new AnalyticsResource($analytics->execute($request->workspace(), $request->postId())))->resolve($request),
        ]);
    }
}
