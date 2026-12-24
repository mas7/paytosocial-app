<?php

namespace App\Modules\Workspaces\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Actions\AcceptInvitation;
use App\Modules\Workspaces\Actions\CancelInvitation;
use App\Modules\Workspaces\Actions\InviteMember;
use App\Modules\Workspaces\Actions\ReissueInvitation;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Http\Requests\InviteMemberRequest;
use App\Modules\Workspaces\Http\Resources\WorkspaceInvitationResource;
use App\Modules\Workspaces\Http\Resources\WorkspaceResource;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Queries\InvitationPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WorkspaceInvitationController extends Controller
{
    public function store(InviteMemberRequest $request, Workspace $workspace, InviteMember $invite): WorkspaceInvitationResource
    {
        $role = WorkspaceRole::from($request->string('role')->toString());
        Gate::authorize('invite', [$workspace, $role]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $result = $invite->execute($user, $workspace, $request->string('email')->toString(), $role);

        return (new WorkspaceInvitationResource($result['invitation']))->additional(['token' => $result['token']]);
    }

    public function preview(Request $request, string $token, InvitationPreview $preview): JsonResponse
    {
        return ApiResponse::json($request, ['data' => $preview->execute($token)]);
    }

    public function accept(Request $request, AcceptInvitation $accept): WorkspaceResource
    {
        $request->validate(['token' => ['required', 'string', 'max:256']]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return new WorkspaceResource($accept->execute($user, $request->string('token')->toString()));
    }

    public function cancel(Request $request, Workspace $workspace, WorkspaceInvitation $invitation, CancelInvitation $cancel): Response
    {
        Gate::authorize('invite', [$workspace, $invitation->role]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $cancel->execute($user, $invitation);

        return response()->noContent();
    }

    public function reissue(Request $request, Workspace $workspace, WorkspaceInvitation $invitation, ReissueInvitation $reissue): WorkspaceInvitationResource
    {
        Gate::authorize('invite', [$workspace, $invitation->role]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $result = $reissue->execute($user, $invitation);

        return (new WorkspaceInvitationResource($result['invitation']))->additional(['token' => $result['token']]);
    }
}
