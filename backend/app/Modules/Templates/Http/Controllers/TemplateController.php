<?php

namespace App\Modules\Templates\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Models\User;
use App\Modules\Templates\Actions\CreateTemplate;
use App\Modules\Templates\Actions\DeleteTemplate;
use App\Modules\Templates\Actions\UpdateTemplate;
use App\Modules\Templates\Actions\UseTemplate;
use App\Modules\Templates\Http\Requests\StoreTemplateRequest;
use App\Modules\Templates\Http\Requests\UpdateTemplateRequest;
use App\Modules\Templates\Http\Resources\TemplateResource;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Templates\Queries\ListTemplates;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TemplateController extends Controller
{
    public function index(Request $request, Workspace $workspace, ListTemplates $list): JsonResponse
    {
        Gate::authorize('viewAny', [PostTemplate::class, $workspace]);
        $validated = $request->validate([
            'category' => ['nullable', 'string', Rule::in(['all', 'promotional', 'engagement', 'announcement', 'educational', 'other'])],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $templates = $list->execute($workspace, $validated['category'] ?? null, $validated['search'] ?? null)
            ->map(fn (PostTemplate $template): array => (new TemplateResource($template))->resolve($request))->all();

        return ApiResponse::json($request, ['success' => true, 'templates' => $templates]);
    }

    public function show(Request $request, Workspace $workspace, string $template): JsonResponse
    {
        $templateModel = $this->find($workspace, $template);
        Gate::authorize('view', $templateModel);

        return ApiResponse::json($request, [
            'success' => true,
            'template' => (new TemplateResource($templateModel))->resolve($request),
        ]);
    }

    public function store(StoreTemplateRequest $request, Workspace $workspace, CreateTemplate $create): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $template = $create->execute($user, $workspace, $request->validated());

        return ApiResponse::json($request, [
            'success' => true,
            'template' => (new TemplateResource($template))->resolve($request),
        ], 201);
    }

    public function update(UpdateTemplateRequest $request, Workspace $workspace, string $template, UpdateTemplate $update): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $updated = $update->execute($user, $request->resolvedTemplate(), $request->validated());

        return ApiResponse::json($request, [
            'success' => true,
            'template' => (new TemplateResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, Workspace $workspace, string $template, DeleteTemplate $delete): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $delete->execute($user, $this->find($workspace, $template));

        return ApiResponse::json($request, ['success' => true, 'message' => 'Template deleted successfully']);
    }

    public function useTemplate(Request $request, Workspace $workspace, string $template, UseTemplate $use): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $templateModel = $use->execute($user, $this->find($workspace, $template));

        return ApiResponse::json($request, [
            'success' => true,
            'templateData' => [
                'content' => $templateModel->content,
                'media_placeholders' => $templateModel->media_placeholders,
                'platforms' => $templateModel->platforms,
                'tags' => $templateModel->tags,
                'category' => $templateModel->category,
            ],
        ]);
    }

    private function find(Workspace $workspace, string $id): PostTemplate
    {
        return PostTemplate::where('workspace_id', $workspace->id)->whereKey($id)->firstOrFail();
    }
}
