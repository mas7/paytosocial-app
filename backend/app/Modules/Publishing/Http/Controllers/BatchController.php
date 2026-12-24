<?php

namespace App\Modules\Publishing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Actions\ExecutePostBatch;
use App\Modules\Publishing\Http\Requests\BatchRequest;
use App\Modules\Publishing\Http\Resources\PostResource;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

class BatchController extends Controller
{
    public function store(BatchRequest $request, ExecutePostBatch $execute): JsonResponse
    {
        $results = $execute->execute($this->actor($request), $this->workspace($request), $request->operations());
        $results = array_map(function (array $result) use ($request): array {
            $post = $result['post'] ?? null;
            unset($result['post']);
            if ($post instanceof Post) {
                $result['data'] = (new PostResource($post))->resolve($request);
            }

            return $result;
        }, $results);
        $succeeded = count(array_filter($results, fn (array $result): bool => $result['success']));

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'results' => $results,
            'summary' => ['total' => count($results), 'succeeded' => $succeeded, 'failed' => count($results) - $succeeded],
        ]]);
    }

    private function workspace(Request $request): Workspace
    {
        $workspace = $request->attributes->get('workspace');

        return $workspace instanceof Workspace
            ? $workspace
            : throw new LogicException('Batch workspace authorization has not run.');
    }

    private function actor(Request $request): User
    {
        $key = $request->attributes->get('api_key');

        return $key instanceof WorkspaceApiKey && $key->creator instanceof User
            ? $key->creator
            : throw new LogicException('Batch actor authorization has not run.');
    }
}
