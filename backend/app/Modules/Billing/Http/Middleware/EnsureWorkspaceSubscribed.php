<?php

namespace App\Modules\Billing\Http\Middleware;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Workspaces\Models\Workspace;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after the workspace (session) or API key middleware has resolved the
 * workspace. When its owner has neither an active subscription nor a free
 * trial, the workspace stays readable but every change returns 402. Without a
 * resolved workspace it fails closed with the standard 403.
 */
class EnsureWorkspaceSubscribed
{
    public function __construct(private SubscriptionAccess $subscriptionAccess) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->attributes->get('workspace');

        if (! $workspace instanceof Workspace) {
            throw new AuthorizationException;
        }

        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $this->subscriptionAccess->ensureWorkspaceAccess($workspace);

        return $next($request);
    }
}
