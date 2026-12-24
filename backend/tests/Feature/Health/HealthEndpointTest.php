<?php

use App\Exceptions\DomainException;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Redis\Connections\Connection as RedisConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

uses(LazilyRefreshDatabase::class);

function healthyDependencies(): void
{
    $database = Mockery::mock(ConnectionInterface::class);
    $database->allows('select')->with('select 1')->andReturn([1]);
    DB::shouldReceive('connection')->andReturn($database);

    $redis = Mockery::mock(RedisConnection::class);
    $redis->allows('command')->with('ping')->andReturn('PONG');
    Redis::shouldReceive('connection')->andReturn($redis);
}

it('returns ok after PostgreSQL and Redis respond', function () {
    healthyDependencies();

    $response = $this->getJson('/api/v1/health');

    $response->assertOk()->assertJsonStructure(['status', 'request_id']);
    expect($response->json('status'))->toBe('ok')
        ->and($response->json('request_id'))->toStartWith('req_')
        ->and($response->headers->get('X-Request-ID'))->toBe($response->json('request_id'));
});

it('returns 503 without leaking PostgreSQL connection details', function () {
    $database = Mockery::mock(ConnectionInterface::class);
    $database->allows('select')->andThrow(new RuntimeException('postgresql://secret@database/paytosocial'));
    DB::shouldReceive('connection')->andReturn($database);

    $response = $this->getJson('/api/v1/health');

    $response->assertServiceUnavailable()->assertJsonStructure(['status', 'request_id']);
    expect($response->getContent())->not->toContain('secret', 'postgresql://', 'database');
});

it('returns 503 without leaking Redis connection details', function () {
    $database = Mockery::mock(ConnectionInterface::class);
    $database->allows('select')->andReturn([1]);
    DB::shouldReceive('connection')->andReturn($database);

    $redis = Mockery::mock(RedisConnection::class);
    $redis->allows('command')->andThrow(new RuntimeException('redis://secret@cache/0'));
    Redis::shouldReceive('connection')->andReturn($redis);

    $response = $this->getJson('/api/v1/health');

    $response->assertServiceUnavailable()->assertJsonStructure(['status', 'request_id']);
    expect($response->getContent())->not->toContain('secret', 'redis://', 'cache');
});

it('maps API exceptions to the stable error envelope', function (Closure $exception, int $status, string $type, string $code) {
    Route::middleware('api')->get('/api/v1/test-error', function () use ($exception): never {
        throw $exception();
    });

    $response = $this->getJson('/api/v1/test-error');

    $response->assertStatus($status)->assertJsonPath('error.type', $type)->assertJsonPath('error.code', $code);
    expect($response->json('error.request_id'))->toBeString()->toStartWith('req_')
        ->and($response->headers->get('X-Request-ID'))->toBe($response->json('error.request_id'));
})->with([
    'validation returns 422' => [fn () => ValidationException::withMessages(['name' => ['Name is required.']]), 422, 'validation_error', 'VALIDATION_FAILED'],
    'unauthenticated returns 401' => [fn () => new AuthenticationException, 401, 'authentication_error', 'UNAUTHENTICATED'],
    'subscription required returns 402' => [fn () => new DomainException('An active subscription is required.', 'billing_error', 'SUBSCRIPTION_REQUIRED', 402), 402, 'billing_error', 'SUBSCRIPTION_REQUIRED'],
    'forbidden returns 403' => [fn () => new AuthorizationException, 403, 'authorization_error', 'FORBIDDEN'],
    'missing cross-workspace resource returns 404' => [fn () => new ModelNotFoundException, 404, 'not_found_error', 'NOT_FOUND'],
    'conflict returns 409' => [fn () => new ConflictHttpException, 409, 'conflict_error', 'CONFLICT'],
    'rate limit returns 429' => [fn () => new TooManyRequestsHttpException, 429, 'rate_limit_error', 'RATE_LIMIT_EXCEEDED'],
    'unexpected error returns 500' => [fn () => new RuntimeException('database password leaked'), 500, 'server_error', 'INTERNAL_ERROR'],
]);

it('does not expose unexpected exception messages', function () {
    Route::middleware('api')->get('/api/v1/test-error-message', function (): never {
        throw new RuntimeException('database password leaked');
    });

    $response = $this->getJson('/api/v1/test-error-message');

    $response->assertInternalServerError();
    expect($response->getContent())->not->toContain('database password leaked');
});

it('preserves HTTP exception statuses and headers', function (Closure $exception, int $status, array $headers) {
    Route::middleware('api')->get('/api/v1/test-http-error', function () use ($exception): never {
        throw $exception();
    });

    $response = $this->getJson('/api/v1/test-http-error');

    $response->assertStatus($status);

    foreach ($headers as $name => $value) {
        $response->assertHeader($name, $value);
    }
})->with([
    'policy-hidden 404' => [fn () => new HttpException(404, 'Resource not found.'), 404, []],
    'method not allowed' => [fn () => new MethodNotAllowedHttpException(['POST']), 405, ['Allow' => 'POST']],
    'rate limited' => [
        fn () => new TooManyRequestsHttpException(60, headers: [
            'X-RateLimit-Limit' => '10',
            'X-RateLimit-Remaining' => '0',
            'X-RateLimit-Reset' => '1788566400',
        ]),
        429,
        [
            'Retry-After' => '60',
            'X-RateLimit-Limit' => '10',
            'X-RateLimit-Remaining' => '0',
            'X-RateLimit-Reset' => '1788566400',
        ],
    ],
]);

it('assigns one request ID when an API route is missing', function () {
    $response = $this->getJson('/api/v1/missing-route');

    $response->assertNotFound();
    $requestId = $response->json('error.request_id');
    $this->assertIsString($requestId);
    expect($requestId)->toStartWith('req_')
        ->and($response->headers->get('X-Request-ID'))->toBe($requestId);
});

it('resolves a valid workspace identifier from the transport boundary', function () {
    $member = WorkspaceMember::factory()->create();
    Route::middleware(['api', 'workspace'])->get('/api/v1/test-workspace', fn () => response()->json([
        'workspace_id' => request()->attributes->get('workspace_id'),
    ]));

    $response = $this->actingAs($member->user)->withHeader('X-Workspace-ID', $member->workspace_id)
        ->getJson('/api/v1/test-workspace');

    $response->assertOk()->assertJsonPath('workspace_id', $member->workspace_id);
});

it('resolves a valid workspace identifier from the route', function () {
    $member = WorkspaceMember::factory()->create();
    Route::middleware(['api', 'workspace'])->get('/api/v1/test-workspace/{workspace}', fn () => response()->json([
        'workspace_id' => request()->attributes->get('workspace_id'),
    ]));

    $response = $this->actingAs($member->user)->getJson('/api/v1/test-workspace/'.$member->workspace_id);

    $response->assertOk()->assertJsonPath('workspace_id', $member->workspace_id);
});

it('returns 422 when route and header workspace identifiers differ', function () {
    Route::middleware(['api', 'workspace'])->get('/api/v1/test-workspace/{workspace}', fn () => response()->noContent());

    $response = $this->withHeader('X-Workspace-ID', '019924d8-d52e-76f4-9fdb-f4f9fe52a011')
        ->getJson('/api/v1/test-workspace/019924d8-d52e-76f4-9fdb-f4f9fe52a010');

    $response->assertUnprocessable()
        ->assertJsonPath('error.details.errors.workspace_id.0', 'The workspace identifiers do not match.');
});

it('returns 422 for an invalid workspace transport identifier', function () {
    Route::middleware(['api', 'workspace'])->get('/api/v1/test-workspace', fn () => response()->noContent());

    $response = $this->withHeader('X-Workspace-ID', 'not-a-uuid')->getJson('/api/v1/test-workspace');

    $response->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');
});
