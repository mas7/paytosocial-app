<?php

namespace App\Http\Middleware;

use App\Modules\Workspaces\Models\WorkspaceMember;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ResolveWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeWorkspace = $request->route('workspace');
        $routeWorkspaceId = $routeWorkspace instanceof UrlRoutable
            ? $routeWorkspace->getRouteKey()
            : $routeWorkspace;
        $headerWorkspaceId = $request->header((string) config('paytosocial.workspace_header'));

        if ($routeWorkspaceId && $headerWorkspaceId && $routeWorkspaceId !== $headerWorkspaceId) {
            throw ValidationException::withMessages([
                'workspace_id' => ['The workspace identifiers do not match.'],
            ]);
        }

        $workspaceId = $routeWorkspaceId ?: $headerWorkspaceId;

        if (! is_string($workspaceId) || ! Str::isUuid($workspaceId)) {
            throw ValidationException::withMessages([
                'workspace_id' => ['A valid workspace identifier is required.'],
            ]);
        }

        $request->attributes->set('workspace_id', $workspaceId);

        $user = $request->user();
        if (! $user) {
            throw new AuthenticationException;
        }

        $membership = WorkspaceMember::with('workspace')
            ->where('workspace_id', $workspaceId)->where('user_id', $user->getAuthIdentifier())->firstOrFail();
        $request->attributes->set('workspace', $membership->workspace);
        $request->attributes->set('workspace_membership', $membership);
        if ($request->route('workspace') !== null) {
            $request->route()->setParameter('workspace', $membership->workspace);
        }

        return $next($request);
    }
}
