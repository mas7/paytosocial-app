<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * The frontend's contract test (tests/contract/laravel-api-contract.test.ts)
 * checks its API calls and the OpenAPI document against a snapshot of these
 * routes. This test keeps that snapshot true. After changing /api/v1 routes,
 * regenerate it with UPDATE_ROUTE_SNAPSHOT=1.
 */
test('the committed /api/v1 route snapshot matches the routes Laravel serves', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn (RoutingRoute $route): array => collect($route->methods())
            ->reject(fn (string $method): bool => $method === 'HEAD')
            ->map(fn (string $method): array => [
                'method' => $method,
                'path' => '/'.$route->uri(),
                'auth' => routeAuth($route),
            ])
            ->all())
        ->sortBy(fn (array $route): string => $route['path'].' '.$route['method'])
        ->values()
        ->all();

    $file = dirname(__DIR__, 4).'/tests/contract/fixtures/laravel-routes.json';

    if (getenv('UPDATE_ROUTE_SNAPSHOT') === '1') {
        file_put_contents($file, json_encode($routes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    expect(json_decode((string) file_get_contents($file), true))
        ->toBe($routes, 'The /api/v1 routes changed. Regenerate the snapshot with UPDATE_ROUTE_SNAPSHOT=1 and review the diff.');
});

/** Who may call a route: a signed-in session, an API key, or anyone. */
function routeAuth(RoutingRoute $route): string
{
    $middleware = implode(' ', $route->gatherMiddleware());

    return match (true) {
        str_contains($middleware, 'AuthenticateApiKey') || str_contains($middleware, 'api.key') => 'api_key',
        str_contains($middleware, 'auth:sanctum') || str_contains($middleware, 'Authenticate:sanctum') => 'session',
        default => 'public',
    };
}
