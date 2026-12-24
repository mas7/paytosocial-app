<?php

namespace App\Modules\Workspaces\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Actions\ChangeMemberRole;
use App\Modules\Workspaces\Actions\RemoveMember;
use App\Modules\Workspaces\Actions\TransferWorkspaceOwnership;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkspaceMemberController extends Controller
{
    public function update(Request $request, Workspace $workspace, WorkspaceMember $member, ChangeMemberRole $change): Response
    {
        $request->validate(['role' => ['required', Rule::enum(WorkspaceRole::class)]]);
        $role = WorkspaceRole::from($request->string('role')->toString());
        Gate::authorize('changeRole', [$member, $role]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $change->execute($user, $member, $role);

        return response()->noContent();
    }

    public function destroy(Request $request, Workspace $workspace, WorkspaceMember $member, RemoveMember $remove): Response
    {
        Gate::authorize('delete', $member);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $remove->execute($user, $member);

        return response()->noContent();
    }

    public function transfer(Request $request, Workspace $workspace, WorkspaceMember $member, TransferWorkspaceOwnership $transfer): Response
    {
        Gate::authorize('permission', [$workspace, WorkspacePermission::TransferOwnership]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $transfer->execute($user, $workspace, $member);

        return response()->noContent();
    }
}
