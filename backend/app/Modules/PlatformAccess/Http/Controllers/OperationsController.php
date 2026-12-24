<?php

namespace App\Modules\PlatformAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Actions\RecordInternalAudit;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OperationsController extends Controller
{
    public function probe(Request $request, RecordInternalAudit $recordAudit): JsonResponse
    {
        Gate::authorize(InternalPermission::PlatformOperationsRun->value);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $requestId = $request->attributes->get('request_id');

        $recordAudit->execute(
            actor: $actor,
            capability: InternalPermission::PlatformOperationsRun,
            targetType: 'platform_operations',
            targetId: 'probe',
            requestId: is_string($requestId) ? $requestId : null,
            after: ['status' => 'ok'],
        );

        return ApiResponse::json($request, ['data' => ['status' => 'ok']]);
    }
}
