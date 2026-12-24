<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticateMachine;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SignOutBeforeGuestRequest;
use App\Modules\Billing\Http\Middleware\EnsureWorkspaceSubscribed;
use App\Modules\DeveloperPlatform\Http\Middleware\AuthenticateApiKey;
use App\Modules\DeveloperPlatform\Http\Middleware\RequireApiScope;
use App\Modules\PlatformAccess\Http\Middleware\BlockWhileImpersonating;
use App\Modules\PlatformAccess\Http\Middleware\EndRevokedImpersonation;
use App\Modules\SocialAccounts\Http\OAuthBrowserCookie;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Modules/Media/Console/Commands',
        __DIR__.'/../app/Modules/Billing/Console/Commands',
        __DIR__.'/../app/Modules/Publishing/Console/Commands',
        __DIR__.'/../app/Modules/SocialAccounts/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->authenticateSessions();
        $middleware->redirectGuestsTo(
            fn (): string => rtrim((string) config('paytosocial.frontend_url'), '/').'/auth/sign-in',
        );
        $middleware->statefulApi();
        // Read on the provider's callback, which is not a frontend request, so nothing would decrypt it.
        $middleware->encryptCookies(except: [OAuthBrowserCookie::NAME]);
        // An impersonation ends as soon as its admin is deleted, demoted or changes password.
        $middleware->api(prepend: AssignRequestId::class, append: EndRevokedImpersonation::class);
        $middleware->alias([
            // Fortify's guest-only routes: a JSON request from a still-remembered browser signs out instead of redirecting.
            'guest' => SignOutBeforeGuestRequest::class,
            'workspace' => ResolveWorkspace::class,
            'api.key' => AuthenticateApiKey::class,
            'api.scope' => RequireApiScope::class,
            'machine' => AuthenticateMachine::class,
            'subscribed' => EnsureWorkspaceSubscribed::class,
            'not-impersonating' => BlockWhileImpersonating::class,
        ]);
        $middleware->web(append: [
            EndRevokedImpersonation::class,
            // Fortify's password and profile routes have no per-route middleware hook.
            BlockWhileImpersonating::class.':user-password.update,user-profile-information.update',
        ]);
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveWorkspace::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(new ApiExceptionRenderer);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
