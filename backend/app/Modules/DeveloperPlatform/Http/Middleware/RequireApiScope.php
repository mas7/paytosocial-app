<?php

namespace App\Modules\DeveloperPlatform\Http\Middleware;

use App\Modules\DeveloperPlatform\Enums\ApiScope;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

class RequireApiScope
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $apiKey = $request->attributes->get('api_key');
        if (! $apiKey instanceof WorkspaceApiKey) {
            throw new AuthorizationException;
        }

        foreach ($scopes as $scope) {
            $requiredScope = ApiScope::tryFrom($scope)
                ?? throw new LogicException("Unknown API scope [{$scope}].");

            if (! $apiKey->hasScope($requiredScope)) {
                throw new AuthorizationException;
            }
        }

        return $next($request);
    }
}
