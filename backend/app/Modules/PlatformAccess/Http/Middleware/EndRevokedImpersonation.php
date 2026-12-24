<?php

namespace App\Modules\PlatformAccess\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every session request (`web` and `api` groups). While a platform
 * admin impersonates a customer, it checks the admin on each request: the
 * account must still exist, its password must still be the one impersonation
 * started with, and it must still hold platform.users.impersonate (except on
 * the stop route, which only returns the admin to their own account). When a
 * check fails the whole session ends with a 401, so revoking or rotating the
 * admin also cuts off the customer session they opened.
 *
 * It also puts the impersonator's id in the log context, so log lines written
 * during the impersonation show who was acting.
 */
class EndRevokedImpersonation
{
    public function __construct(private SessionImpersonator $impersonator) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $this->impersonator->isImpersonating($request->session())) {
            return $next($request);
        }

        $admin = $this->impersonator->verified($request->session());

        if (! $this->mayContinue($request, $admin)) {
            $this->endSession($request);

            throw new AuthenticationException('Unauthenticated.');
        }

        Context::add('impersonator_id', $admin?->id);

        return $next($request);
    }

    private function mayContinue(Request $request, ?User $admin): bool
    {
        if ($admin === null) {
            return false;
        }

        return $request->routeIs('api.v1.admin.impersonation.stop')
            || $admin->can(InternalPermission::PlatformUsersImpersonate->value);
    }

    private function endSession(Request $request): void
    {
        $guard = Auth::guard('web');

        if ($guard instanceof SessionGuard) {
            $guard->logoutCurrentDevice();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
