<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Billing\Http\Requests\WorkspacePlanRequest;
use App\Modules\Billing\Http\Resources\SubscriptionResource;
use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Queries\WorkspaceOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

/**
 * The owner's plan that covers a workspace, and whether the workspace can
 * reach social platforms. Members see the plan but not whether the owner
 * can manage billing.
 */
class WorkspacePlanController extends Controller
{
    public function show(WorkspacePlanRequest $request, Workspace $workspace, WorkspaceOwner $owners, SubscriptionAccess $access): JsonResponse
    {
        $owner = $owners->execute($workspace);
        $blockedReason = $access->blockedReason($workspace);

        return ApiResponse::json($request, ['data' => [
            'owner' => $owner === null ? null : ['name' => $owner->name, 'email' => $owner->email],
            'plan' => $owner === null ? null : Arr::except((new SubscriptionResource($owner))->resolve($request), ['can_manage']),
            'can_publish' => $blockedReason === null,
            'blocked_reason' => $blockedReason,
        ]]);
    }
}
