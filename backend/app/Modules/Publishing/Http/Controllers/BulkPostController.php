<?php

namespace App\Modules\Publishing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Actions\BulkDeletePosts;
use App\Modules\Publishing\Actions\BulkUpdatePosts;
use App\Modules\Publishing\Http\Requests\BulkDeletePostsRequest;
use App\Modules\Publishing\Http\Requests\BulkUpdatePostsRequest;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

class BulkPostController extends Controller
{
    public function update(BulkUpdatePostsRequest $request, Workspace $workspace, BulkUpdatePosts $update): JsonResponse
    {
        $data = $request->postUpdates();
        $count = $update->execute($this->actor($request), $workspace, $data['post_ids'], $data['updates']);

        return ApiResponse::json($request, ['success' => true, 'data' => ['updated_count' => $count]]);
    }

    public function destroy(BulkDeletePostsRequest $request, Workspace $workspace, BulkDeletePosts $delete): JsonResponse
    {
        $count = $delete->execute($this->actor($request), $workspace, $request->postIds());

        return ApiResponse::json($request, ['success' => true, 'data' => ['deleted_count' => $count]]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if ($user instanceof User) {
            return $user;
        }

        $key = $request->attributes->get('api_key');

        return $key instanceof WorkspaceApiKey && $key->creator instanceof User
            ? $key->creator
            : throw new LogicException('Bulk post authorization has not run.');
    }
}
