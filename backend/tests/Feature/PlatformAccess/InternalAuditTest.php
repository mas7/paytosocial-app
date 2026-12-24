<?php

use App\Modules\Identity\Actions\DeleteAccount;
use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Actions\RecordInternalAudit;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Models\InternalAuditLog;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(LazilyRefreshDatabase::class);

it('recursively removes secrets and payment instruments from internal audit metadata', function () {
    $actor = User::factory()->create();

    $audit = app(RecordInternalAudit::class)->execute(
        actor: $actor,
        capability: InternalPermission::PlatformOperationsRun,
        targetType: 'user',
        targetId: 'target-id',
        requestId: 'req_audit-test',
        before: [
            'name' => 'Visible',
            'password' => 'hidden-password',
            'nested' => [
                'accessToken' => 'hidden-token',
                ['card_number' => '4111111111111111', 'note' => 'Visible note'],
            ],
        ],
        after: [
            'credentials' => ['secret' => 'hidden-secret'],
            'payment_method' => ['id' => 'pm_hidden'],
            'pan' => '4242424242424242',
            'exp_month' => 12,
            'exp_year' => 2030,
            'oauth_state' => 'hidden-oauth-state',
            'status' => 'ok',
        ],
    );

    expect($audit->before)->toBe([
        'name' => 'Visible',
        'password' => '[REDACTED]',
        'nested' => [
            'accessToken' => '[REDACTED]',
            ['card_number' => '[REDACTED]', 'note' => 'Visible note'],
        ],
    ])->and($audit->after)->toBe([
        'credentials' => '[REDACTED]',
        'payment_method' => '[REDACTED]',
        'pan' => '[REDACTED]',
        'exp_month' => '[REDACTED]',
        'exp_year' => '[REDACTED]',
        'oauth_state' => '[REDACTED]',
        'status' => 'ok',
    ])->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->capability)->toBe('platform.operations.run')
        ->and($audit->target_type)->toBe('user')
        ->and($audit->target_id)->toBe('target-id')
        ->and($audit->request_id)->toBe('req_audit-test')
        ->and($audit->created_at)->not->toBeNull();

    expect($audit->toJson())->not->toContain(
        'hidden-password',
        'hidden-token',
        '4111111111111111',
        'hidden-secret',
        'pm_hidden',
        '4242424242424242',
        'hidden-oauth-state',
    );
});

it('rejects unsupported audit metadata values before writing', function () {
    $actor = User::factory()->create();
    $resource = fopen('php://memory', 'r');

    try {
        foreach ([(object) ['password' => 'hidden-object-secret'], $resource] as $value) {
            expect(fn () => app(RecordInternalAudit::class)->execute(
                actor: $actor,
                capability: InternalPermission::PlatformOperationsRun,
                targetType: 'test',
                targetId: null,
                requestId: 'req_unsupported',
                after: ['nested' => [['payload' => $value]]],
            ))->toThrow(InvalidArgumentException::class);
        }
    } finally {
        fclose($resource);
    }

    $this->assertDatabaseCount('internal_audit_logs', 0);
});

it('keeps immutable actor attribution after account deletion', function () {
    $actor = User::factory()->create();
    $actorId = $actor->id;
    $audit = app(RecordInternalAudit::class)->execute(
        actor: $actor,
        capability: InternalPermission::PlatformOperationsRun,
        targetType: 'user',
        targetId: $actorId,
        requestId: 'req_delete-actor',
    );

    app(DeleteAccount::class)->execute($actor);

    $this->assertModelMissing($actor);
    $this->assertDatabaseHas('internal_audit_logs', ['id' => $audit->id, 'actor_id' => $actorId]);
});

it('audits an authorized operations probe with its request id', function () {
    $operator = User::factory()->create();
    Permission::findOrCreate(InternalPermission::PlatformOperationsRun->value, 'web');
    $operator->givePermissionTo(InternalPermission::PlatformOperationsRun);

    $response = $this->actingAs($operator)->postJson('/api/v1/admin/operations/probe')->assertOk();
    $requestId = $response->headers->get('X-Request-ID');

    $audit = InternalAuditLog::sole();
    expect($requestId)->toBeString()
        ->and($audit->actor_id)->toBe($operator->id)
        ->and($audit->capability)->toBe('platform.operations.run')
        ->and($audit->target_type)->toBe('platform_operations')
        ->and($audit->target_id)->toBe('probe')
        ->and($audit->request_id)->toBe($requestId);
});

it('does not audit a rejected operations probe', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/admin/operations/probe')
        ->assertForbidden();

    $this->assertDatabaseCount('internal_audit_logs', 0);
});
