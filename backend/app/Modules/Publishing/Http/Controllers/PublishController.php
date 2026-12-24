<?php

namespace App\Modules\Publishing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Publishing\Actions\PublishPost;
use App\Modules\Publishing\Actions\ResolvePublishingTarget;
use App\Modules\Publishing\Http\Requests\PublishPostRequest;
use App\Modules\Publishing\Http\Requests\ResolvePublishingTargetRequest;
use App\Modules\Publishing\Http\Resources\PostResource;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;
use LogicException;

class PublishController extends Controller
{
    public function publishApi(PublishPostRequest $request, string $post, PublishPost $publish): JsonResponse
    {
        $workspace = $request->attributes->get('workspace');

        return $workspace instanceof Workspace
            ? $this->publish($request, $workspace, $post, $publish)
            : throw new LogicException('API key workspace resolution has not run.');
    }

    public function publishForWorkspace(PublishPostRequest $request, Workspace $workspace, string $post, PublishPost $publish): JsonResponse
    {
        return $this->publish($request, $workspace, $post, $publish);
    }

    private function publish(PublishPostRequest $request, Workspace $workspace, string $post, PublishPost $publish): JsonResponse
    {
        $published = $publish->execute($workspace, $post, $request->targetIds());

        return ApiResponse::json($request, ['success' => true, 'data' => (new PostResource($published))->resolve($request)], 202);
    }

    public function resolve(ResolvePublishingTargetRequest $request, Workspace $workspace, string $target, ResolvePublishingTarget $resolve): JsonResponse
    {
        $validated = $request->validated();
        $post = $resolve->execute($request->actor(), $workspace, $target, $validated['outcome'], $validated['external_url'] ?? null);

        return ApiResponse::json($request, ['success' => true, 'data' => (new PostResource($post))->resolve($request)]);
    }
}
