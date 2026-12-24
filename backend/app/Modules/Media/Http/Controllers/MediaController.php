<?php

namespace App\Modules\Media\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Media\Actions\UploadMedia;
use App\Modules\Media\Http\Requests\UploadMediaRequest;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;

class MediaController extends Controller
{
    public function store(UploadMediaRequest $request, UploadMedia $upload): JsonResponse
    {
        $apiKey = $request->apiKey();
        $result = $upload->execute($apiKey->workspace_id, $request->mediaFiles());

        return ApiResponse::json($request, ['success' => true, 'data' => $result]);
    }

    public function storeForWorkspace(UploadMediaRequest $request, Workspace $workspace, UploadMedia $upload): JsonResponse
    {
        $result = $upload->execute($workspace->id, $request->mediaFiles());

        return ApiResponse::json($request, ['success' => true, 'data' => $result]);
    }
}
