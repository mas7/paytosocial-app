<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `guest` middleware on Fortify's sign-in, sign-up and password routes. The frontend shows those pages
 * whenever it has no session cookie, but Laravel can still recognise the browser through its remember-me
 * cookie after the 2-hour session cookie expires. Redirecting that JSON request (the default) sends the SPA
 * to a URL it may not follow, so the sign-in fails as a network error. Instead, JSON requests sign the old
 * user out and start a fresh session, then continue as a guest. Browser form posts keep the redirect.
 */
class SignOutBeforeGuestRequest extends RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        if (! $request->expectsJson()) {
            return parent::handle($request, $next, ...$guards);
        }

        $signedOut = false;

        foreach ($guards === [] ? [null] : $guards as $guard) {
            $auth = Auth::guard($guard);

            if ($auth->check()) {
                $auth->logout();
                $signedOut = true;
            }
        }

        if ($signedOut && $request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }
}
