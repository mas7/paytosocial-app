<?php

namespace App\Modules\PlatformAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Actions\StartImpersonation;
use App\Modules\PlatformAccess\Actions\StopImpersonation;
use App\Modules\PlatformAccess\Http\Requests\StartImpersonationRequest;
use App\Modules\PlatformAccess\Http\Requests\StopImpersonationRequest;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Switches the session between a platform admin and the customer they
 * impersonate. Signing in on the `web` guard fires Login, which rewrites the
 * session password hash, so AuthenticateSession keeps the switched session.
 */
class ImpersonationController extends Controller
{
    /** The bound user is read by StartImpersonationRequest. */
    public function store(StartImpersonationRequest $request, User $user, StartImpersonation $start, SessionImpersonator $impersonator): JsonResponse
    {
        $admin = $request->admin();
        $customer = $request->target();

        $start->execute($admin, $customer, $request->requestId());

        Auth::guard('web')->login($customer);
        $request->session()->regenerate();
        $request->session()->put(SessionImpersonator::SESSION_KEY, $admin->id);
        $request->session()->put(SessionImpersonator::FINGERPRINT_KEY, $impersonator->fingerprint($admin));

        return ApiResponse::json($request, ['data' => ['impersonating' => [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
        ]]]);
    }

    public function destroy(StopImpersonationRequest $request, StopImpersonation $stop): Response
    {
        $admin = $stop->execute(
            $request->impersonatorId(),
            $request->impersonatorFingerprint(),
            $request->impersonatedUser(),
            $request->requestId(),
        );

        if ($admin === null) {
            // The admin is gone or their password changed: never sign them back in, end the session.
            $this->endSession($request);

            throw new AuthenticationException('Unauthenticated.');
        }

        Auth::guard('web')->login($admin);
        $request->session()->forget([SessionImpersonator::SESSION_KEY, SessionImpersonator::FINGERPRINT_KEY]);
        $request->session()->regenerate();

        return response()->noContent();
    }

    private function endSession(StopImpersonationRequest $request): void
    {
        $guard = Auth::guard('web');

        if ($guard instanceof SessionGuard) {
            $guard->logoutCurrentDevice();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
