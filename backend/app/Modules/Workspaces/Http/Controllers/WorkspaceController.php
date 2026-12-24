<?php

namespace App\Modules\Workspaces\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Actions\CreateWorkspace;
use App\Modules\Workspaces\Actions\DeleteWorkspace;
use App\Modules\Workspaces\Actions\UpdateWorkspace;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Http\Resources\TeamOverviewResource;
use App\Modules\Workspaces\Http\Resources\WorkspaceResource;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Queries\ListWorkspaces;
use App\Modules\Workspaces\Queries\TeamOverview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public function index(Request $request, ListWorkspaces $list): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return WorkspaceResource::collection($list->execute($user));
    }

    public function store(Request $request, CreateWorkspace $create): WorkspaceResource
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return new WorkspaceResource($create->execute($user, $request->string('name')->toString()));
    }

    public function show(Workspace $workspace): WorkspaceResource
    {
        Gate::authorize('view', $workspace);

        return new WorkspaceResource($workspace);
    }

    public function team(Workspace $workspace, TeamOverview $overview): TeamOverviewResource
    {
        Gate::authorize('view', $workspace);

        return new TeamOverviewResource($overview->execute($workspace));
    }

    public function update(Request $request, Workspace $workspace, UpdateWorkspace $update): WorkspaceResource
    {
        Gate::authorize('permission', [$workspace, WorkspacePermission::EditSettings]);
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9-]+$/', Rule::unique('workspaces', 'slug')->ignore($workspace)],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return new WorkspaceResource($update->execute($user, $workspace, $request->string('name')->toString(), $request->string('slug')->toString()));
    }

    public function destroy(Request $request, Workspace $workspace, DeleteWorkspace $delete): Response
    {
        Gate::authorize('permission', [$workspace, WorkspacePermission::DeleteWorkspace]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $delete->execute($user, $workspace);

        return response()->noContent();
    }
}
