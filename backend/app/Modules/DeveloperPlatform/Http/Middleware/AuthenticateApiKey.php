<?php

namespace App\Modules\DeveloperPlatform\Http\Middleware;

use App\Modules\DeveloperPlatform\Authentication\ApiKeyAuthenticator;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    public function __construct(private readonly ApiKeyAuthenticator $authenticator) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            throw new AuthenticationException;
        }

        $authorization = $request->header('Authorization');

        if (! is_string($authorization)
            || preg_match('/^Bearer (ptsl_live_[A-Za-z0-9]{20})$/D', $authorization, $matches) !== 1) {
            throw new AuthenticationException;
        }

        $apiKey = $this->authenticator->authenticate($matches[1], $request->ip());
        if (! $apiKey) {
            throw new AuthenticationException;
        }

        $request->setUserResolver(fn () => null);
        $request->attributes->set('principal_type', 'api_key');
        $request->attributes->set('api_key', $apiKey);
        $request->attributes->set('workspace_id', $apiKey->workspace_id);
        $request->attributes->set('workspace', $apiKey->workspace);

        return $next($request);
    }
}
