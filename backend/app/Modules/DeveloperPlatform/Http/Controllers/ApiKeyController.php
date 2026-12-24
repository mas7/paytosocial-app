<?php

namespace App\Modules\DeveloperPlatform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\DeveloperPlatform\Actions\CreateApiKey;
use App\Modules\DeveloperPlatform\Actions\RevokeApiKey;
use App\Modules\DeveloperPlatform\Enums\ApiScope;
use App\Modules\DeveloperPlatform\Http\Resources\ApiKeyResource;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ApiKeyController extends Controller
{
    public function index(Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [WorkspaceApiKey::class, $workspace]);

        return ApiKeyResource::collection(WorkspaceApiKey::where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get());
    }

    public function store(Request $request, Workspace $workspace, CreateApiKey $create): JsonResponse
    {
        Gate::authorize('create', [WorkspaceApiKey::class, $workspace]);
        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('workspace_api_keys', 'name')->where('workspace_id', $workspace->id),
            ],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', 'distinct', Rule::enum(ApiScope::class)],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'ip_whitelist' => ['nullable', 'array'],
            'ip_whitelist.*' => ['required', 'string', 'distinct', 'ip'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        /** @var list<string> $scopes */
        $scopes = $validated['scopes'];
        /** @var list<string>|null $ipWhitelist */
        $ipWhitelist = $validated['ip_whitelist'] ?? null;
        $result = $create->execute(
            $user,
            $workspace,
            $validated['name'],
            $scopes,
            $validated['expires_at'] ?? null,
            $ipWhitelist,
        );

        return ApiResponse::json($request, [
            'data' => (new ApiKeyResource($result['api_key']))->resolve($request),
            'raw_key' => $result['raw_key'],
        ], 201);
    }

    public function revoke(Request $request, Workspace $workspace, string $apiKey, RevokeApiKey $revoke): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $revoke->execute($user, $workspace, $apiKey);

        return response()->noContent();
    }
}
