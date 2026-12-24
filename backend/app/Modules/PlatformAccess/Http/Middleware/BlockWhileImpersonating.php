<?php

namespace App\Modules\PlatformAccess\Http\Middleware;

use App\Exceptions\DomainException;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Refuses account-level changes (deletion, billing, password, email) while a
 * platform admin is impersonating the signed-in user. API routes answer with
 * the IMPERSONATION_RESTRICTED error; other routes (Fortify's) with a plain 403.
 *
 * With route names as parameters it only guards those routes. The `web` group
 * runs it that way for Fortify's credential routes, which offer no per-route
 * middleware hook.
 */
class BlockWhileImpersonating
{
    public function __construct(private SessionImpersonator $impersonator) {}

    public function handle(Request $request, Closure $next, string ...$routeNames): Response
    {
        if (! $this->isImpersonating($request) || ! $this->guards($request, $routeNames)) {
            return $next($request);
        }

        if (! $request->is('api/*')) {
            throw new AccessDeniedHttpException('This action is not available while impersonating a user.');
        }

        throw new DomainException(
            'This action is not available while impersonating a user.',
            'authorization_error',
            'IMPERSONATION_RESTRICTED',
            403,
        );
    }

    private function isImpersonating(Request $request): bool
    {
        return $request->hasSession() && $this->impersonator->isImpersonating($request->session());
    }

    /** @param  list<string>  $routeNames */
    private function guards(Request $request, array $routeNames): bool
    {
        return $routeNames === [] || $request->routeIs(...$routeNames);
    }
}
