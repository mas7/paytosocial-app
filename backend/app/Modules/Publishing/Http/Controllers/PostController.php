<?php

namespace App\Modules\Publishing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Actions\CreatePost;
use App\Modules\Publishing\Actions\DeletePost;
use App\Modules\Publishing\Actions\UpdatePost;
use App\Modules\Publishing\Http\Requests\CalendarPostsRequest;
use App\Modules\Publishing\Http\Requests\CreatePostRequest;
use App\Modules\Publishing\Http\Requests\ListPostsRequest;
use App\Modules\Publishing\Http\Requests\UpdatePostRequest;
use App\Modules\Publishing\Http\Resources\PostCollection;
use App\Modules\Publishing\Http\Resources\PostResource;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Queries\CalendarPosts;
use App\Modules\Publishing\Queries\HomeDashboard;
use App\Modules\Publishing\Queries\ListPosts;
use App\Modules\SocialAccounts\Http\Resources\ChannelResource;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PostController extends Controller
{
    public function indexApi(ListPostsRequest $request, ListPosts $list): JsonResponse
    {
        return $this->list($request, $this->workspace($request, null), $list);
    }

    public function indexForWorkspace(ListPostsRequest $request, Workspace $workspace, ListPosts $list): JsonResponse
    {
        return $this->list($request, $workspace, $list);
    }

    private function list(ListPostsRequest $request, Workspace $workspace, ListPosts $list): JsonResponse
    {
        $collection = new PostCollection($list->execute($workspace, $request));

        return ApiResponse::json($request, ['success' => true, 'data' => $collection->resolve($request)]);
    }

    public function storeApi(CreatePostRequest $request, CreatePost $create): JsonResponse
    {
        return $this->storeForResolvedWorkspace($request, $this->workspace($request, null), $create);
    }

    public function storeForWorkspace(CreatePostRequest $request, Workspace $workspace, CreatePost $create): JsonResponse
    {
        return $this->storeForResolvedWorkspace($request, $workspace, $create);
    }

    private function storeForResolvedWorkspace(CreatePostRequest $request, Workspace $workspace, CreatePost $create): JsonResponse
    {
        $post = $create->execute($request->actor(), $workspace, $request->postAttributes());

        return ApiResponse::json($request, ['success' => true, 'data' => (new PostResource($post))->resolve($request)], 201);
    }

    public function showApi(Request $request, string $post): JsonResponse
    {
        return $this->showForResolvedWorkspace($request, $this->workspace($request, null), $post);
    }

    public function showForWorkspace(Request $request, Workspace $workspace, string $post): JsonResponse
    {
        return $this->showForResolvedWorkspace($request, $workspace, $post);
    }

    private function showForResolvedWorkspace(Request $request, Workspace $workspace, string $post): JsonResponse
    {
        $model = Post::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($post)
            ->with('targets')
            ->firstOrFail();
        $user = $request->user();
        if ($user instanceof User) {
            Gate::forUser($user)->authorize('view', $model);
        }

        return ApiResponse::json($request, ['success' => true, 'data' => (new PostResource($model))->resolve($request)]);
    }

    public function updateApi(UpdatePostRequest $request, string $post, UpdatePost $update): JsonResponse
    {
        return $this->updateForResolvedWorkspace($request, $this->workspace($request, null), $post, $update);
    }

    public function updateForWorkspace(UpdatePostRequest $request, Workspace $workspace, string $post, UpdatePost $update): JsonResponse
    {
        return $this->updateForResolvedWorkspace($request, $workspace, $post, $update);
    }

    private function updateForResolvedWorkspace(UpdatePostRequest $request, Workspace $workspace, string $post, UpdatePost $update): JsonResponse
    {
        $updated = $update->execute($workspace, $post, $request->postAttributes());

        return ApiResponse::json($request, ['success' => true, 'data' => (new PostResource($updated))->resolve($request)]);
    }

    public function destroyApi(Request $request, string $post, DeletePost $delete): JsonResponse
    {
        return $this->destroyForResolvedWorkspace($request, $this->workspace($request, null), $post, $delete);
    }

    public function destroyForWorkspace(Request $request, Workspace $workspace, string $post, DeletePost $delete): JsonResponse
    {
        return $this->destroyForResolvedWorkspace($request, $workspace, $post, $delete);
    }

    private function destroyForResolvedWorkspace(Request $request, Workspace $workspace, string $post, DeletePost $delete): JsonResponse
    {
        $model = Post::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($post)
            ->with('targets')
            ->firstOrFail();
        $user = $request->user();
        if ($user instanceof User) {
            Gate::forUser($user)->authorize('delete', $model);
        }
        $delete->execute($workspace, $post);

        return ApiResponse::json($request, ['success' => true, 'message' => 'Post deleted successfully']);
    }

    public function calendar(CalendarPostsRequest $request, Workspace $workspace, CalendarPosts $calendar): JsonResponse
    {
        $range = $request->range();
        $posts = $calendar->execute($workspace, $range['from'], $range['to']);

        return ApiResponse::json($request, ['success' => true, 'posts' => PostResource::collection($posts)->resolve($request)]);
    }

    public function home(Request $request, Workspace $workspace, HomeDashboard $home): JsonResponse
    {
        $dashboard = $home->execute($workspace);

        return ApiResponse::json($request, [
            'success' => true,
            'summary' => $dashboard['summary'],
            'upcoming' => PostResource::collection($dashboard['upcoming'])->resolve($request),
            'channels' => ChannelResource::collection($dashboard['channels'])->resolve($request),
        ]);
    }

    private function workspace(Request $request, ?Workspace $workspace): Workspace
    {
        $resolved = $workspace ?? $request->attributes->get('workspace');

        abort_unless($resolved instanceof Workspace, 404);

        return $resolved;
    }
}
