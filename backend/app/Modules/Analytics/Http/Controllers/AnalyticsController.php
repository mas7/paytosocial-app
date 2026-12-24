<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Analytics\Http\Requests\AnalyticsRangeRequest;
use App\Modules\Analytics\Http\Requests\PublishOutcomesRequest;
use App\Modules\Analytics\Http\Resources\AnalyticsResource;
use App\Modules\Analytics\Queries\PublishOutcomes;
use App\Modules\Analytics\Queries\WorkspaceAnalytics;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function show(AnalyticsRangeRequest $request, WorkspaceAnalytics $analytics): JsonResponse
    {
        return ApiResponse::json($request, [
            'success' => true,
            'data' => (new AnalyticsResource($analytics->execute($request->workspace(), $request->range())))->resolve($request),
        ]);
    }

    public function outcomes(PublishOutcomesRequest $request, Workspace $workspace, PublishOutcomes $outcomes): JsonResponse
    {
        return ApiResponse::json($request, [
            'success' => true,
            'data' => ['events' => $outcomes->execute($workspace, $request->from(), $request->to())],
        ]);
    }
}
