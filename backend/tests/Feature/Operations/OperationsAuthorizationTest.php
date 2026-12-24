<?php

use App\Modules\Identity\Models\User;
use App\Modules\Operations\Support\HorizonStatus;
use App\Modules\PlatformAccess\Enums\InternalRole;
use App\Modules\PlatformAccess\Models\InternalAuditLog;
use App\Modules\Webhooks\Jobs\DeliverWebhookJob;
use Database\Seeders\InternalRoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    $this->seed(InternalRoleSeeder::class);
    $this->support = User::factory()->create();
    $this->support->assignRole(InternalRole::Support->value);
    $this->operator = User::factory()->create();
    $this->operator->assignRole(InternalRole::Operations->value);
    app()->instance(HorizonStatus::class, new class extends HorizonStatus
    {
        public function current(): string
        {
            return 'running';
        }
    });
});

function failedJob(string $exception = 'RuntimeException: boom'): string
{
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid,
        'connection' => 'redis',
        'queue' => 'webhooks',
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => DeliverWebhookJob::class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => DeliverWebhookJob::class, 'command' => serialize(new DeliverWebhookJob('d-1'))]]),
        'exception' => $exception,
        'failed_at' => now(),
    ]);

    return $uuid;
}

it('reports system health to people who can view operations', function () {
    Cache::put('operations:scheduler-heartbeat', now()->subMinute()->toIso8601String());
    failedJob();

    $this->actingAs($this->support)->getJson('/api/v1/admin/operations/health')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.checks.database.ok', true)
        ->assertJsonPath('data.checks.cache.ok', true)
        ->assertJsonPath('data.checks.horizon.status', 'running')
        ->assertJsonPath('data.checks.scheduler.ok', true)
        ->assertJsonPath('data.checks.failed_jobs.count', 1)
        ->assertJsonStructure(['data' => ['checks' => ['queues' => ['publishing', 'webhooks', 'tokens', 'notifications', 'default']]]]);
});

it('reports degraded health when the scheduler has stopped', function () {
    Cache::put('operations:scheduler-heartbeat', now()->subMinutes(10)->toIso8601String());

    $this->actingAs($this->support)->getJson('/api/v1/admin/operations/health')
        ->assertOk()->assertJsonPath('data.status', 'degraded')->assertJsonPath('data.checks.scheduler.ok', false);
});

it('lists failed jobs without payloads and with secrets removed from errors', function () {
    failedJob("RuntimeException: upstream rejected Bearer sk_live_abc123 at https://graph.facebook.com/x?access_token=EAAB999\n#0 trace");

    $response = $this->actingAs($this->support)->getJson('/api/v1/admin/operations/failed-jobs')
        ->assertOk()
        ->assertJsonPath('data.failed_jobs.0.job', 'App\\Modules\\Webhooks\\Jobs\\DeliverWebhookJob')
        ->assertJsonPath('data.failed_jobs.0.queue', 'webhooks')
        ->assertJsonMissingPath('data.failed_jobs.0.payload');

    expect($response->json('data.failed_jobs.0.error'))->not->toContain('sk_live_abc123')->not->toContain('EAAB999')->not->toContain('#0 trace');
});

it('lets only operations run actions, and audits them', function (string $method, Closure $path) {
    $url = $path();

    $this->actingAs($this->support)->json($method, $url)->assertForbidden();
    $this->actingAs($this->operator)->json($method, $url)->assertSuccessful();

    expect(InternalAuditLog::query()->where('actor_id', $this->operator->id)->where('capability', 'platform.operations.run')->count())->toBe(1);
})->with([
    'retry a failed job' => ['POST', fn () => '/api/v1/admin/operations/failed-jobs/'.failedJob().'/retry'],
    'run a scheduled task' => ['POST', fn () => '/api/v1/admin/operations/tasks/dispatch-due-posts/run'],
]);

it('retries a failed job by removing it from the failed list', function () {
    $uuid = failedJob();

    $this->actingAs($this->operator)->postJson("/api/v1/admin/operations/failed-jobs/{$uuid}/retry")->assertOk();

    expect(DB::table('failed_jobs')->where('uuid', $uuid)->exists())->toBeFalse();
});

it('runs only the listed scheduled tasks, never arbitrary commands', function (string $task) {
    $this->actingAs($this->operator)->postJson("/api/v1/admin/operations/tasks/{$task}/run")->assertNotFound();
})->with(['migrate:fresh', 'db:wipe', 'tinker', 'publishing:dispatch-due-posts']);

it('runs each listed scheduled task', function (string $task) {
    $this->actingAs($this->operator)->postJson("/api/v1/admin/operations/tasks/{$task}/run")
        ->assertOk()->assertJsonPath('data.task', $task)->assertJsonPath('data.exit_code', 0);
})->with(['dispatch-due-posts', 'flag-stalled-targets', 'dispatch-token-refreshes', 'send-trial-reminders']);

it('keeps operations closed to ordinary users and guests', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/admin/operations/health')->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/admin/operations/health')->assertUnauthorized();
});

it('opens the Horizon dashboard, which can retry jobs, only to people who run operations', function () {
    expect(Gate::forUser($this->operator)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($this->support)->allows('viewHorizon'))->toBeFalse();
});

it('records a scheduler heartbeat every minute', function () {
    $this->artisan('schedule:run')->assertSuccessful();

    expect(Cache::get('operations:scheduler-heartbeat'))->not->toBeNull();
});
