<?php

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Enums\InternalRole;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InternalRoleSeeder;
use Database\Seeders\PlatformAdminSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(LazilyRefreshDatabase::class);

it('requires authentication for the platform user directory', function () {
    $this->getJson('/api/v1/admin/users')->assertUnauthorized();
});

it('denies the platform user directory to an ordinary user', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/admin/users')
        ->assertForbidden();
});

it('returns real users newest first with safe paginated fields', function () {
    $viewer = User::factory()->create(['created_at' => CarbonImmutable::parse('2026-01-01')]);
    Permission::findOrCreate(InternalPermission::PlatformUsersView->value, 'web');
    $viewer->givePermissionTo(InternalPermission::PlatformUsersView);
    $older = User::factory()->create([
        'name' => 'Older User',
        'email' => 'older@example.com',
        'created_at' => CarbonImmutable::parse('2026-01-02'),
    ]);
    $newer = User::factory()->unverified()->create([
        'name' => 'Newer User',
        'email' => 'newer@example.com',
        'created_at' => CarbonImmutable::parse('2026-01-03'),
        'trial_ends_at' => CarbonImmutable::parse('2026-02-02T00:00:00Z'),
    ]);

    $response = $this->actingAs($viewer)->getJson('/api/v1/admin/users?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.0.email_verified', false)
        ->assertJsonPath('data.0.trial_ends_at', '2026-02-02T00:00:00+00:00')
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('meta.total', 3);

    expect($response->getContent())->not->toContain('password', 'remember_token', 'model_uuid');
});

it('validates the platform user page size', function () {
    $viewer = User::factory()->create();
    Permission::findOrCreate(InternalPermission::PlatformUsersView->value, 'web');
    $viewer->givePermissionTo(InternalPermission::PlatformUsersView);

    $this->actingAs($viewer)->getJson('/api/v1/admin/users?per_page=101')->assertUnprocessable();
});

it('does not turn a platform permission into workspace write access', function () {
    $viewer = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $this->seed(InternalRoleSeeder::class);
    $viewer->user->assignRole(InternalRole::SuperAdmin);

    $this->actingAs($viewer->user)->getJson('/api/v1/admin/users')->assertOk();
    $this->patchJson("/api/v1/workspaces/{$viewer->workspace_id}", [
        'name' => 'Escalated',
        'slug' => 'escalated',
    ])->assertForbidden();
});

it('seeds one deterministic super admin with all internal permissions and a working login', function () {
    config(['paytosocial.platform_admin' => [
        'name' => 'Launch Admin',
        'email' => '  ADMIN@PayToSocial.test ',
        'password' => 'test-admin-password',
    ]]);

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admin = User::sole();
    expect($admin->email)->toBe('admin@paytosocial.test')
        ->and($admin->name)->toBe('Launch Admin')
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and($admin->hasExactRoles(InternalRole::SuperAdmin))->toBeTrue()
        ->and(collect(InternalPermission::cases())->every(
            fn (InternalPermission $permission): bool => $admin->can($permission->value),
        ))->toBeTrue()
        ->and(Role::query()->orderBy('name')->pluck('name')->all())->toBe([
            'finance', 'operations', 'super_admin', 'support',
        ]);
    $this->assertDatabaseCount('model_has_roles', 1);

    $this->postJson('/login', [
        'email' => 'ADMIN@PAYTOSOCIAL.TEST',
        'password' => 'test-admin-password',
    ])->assertOk();
    $this->assertAuthenticatedAs($admin, 'web');
});

it('seeds the fixed internal role permission map', function () {
    $this->seed(InternalRoleSeeder::class);

    expect(Role::findByName(InternalRole::SuperAdmin)->permissions->pluck('name')->sort()->values()->all())->toBe([
        'platform.billing.view', 'platform.operations.run', 'platform.operations.view', 'platform.settings.manage', 'platform.users.impersonate', 'platform.users.view',
    ])->and(Role::findByName(InternalRole::Support)->permissions->pluck('name')->sort()->values()->all())->toBe([
        'platform.operations.view', 'platform.users.view',
    ])->and(Role::findByName(InternalRole::Operations)->permissions->pluck('name')->sort()->values()->all())->toBe([
        'platform.operations.run', 'platform.operations.view',
    ])->and(Role::findByName(InternalRole::Finance)->permissions->pluck('name')->all())->toBe([
        'platform.billing.view',
    ]);
});

it('fails production seeding when the configured admin password is absent', function () {
    config([
        'app.env' => 'production',
        'paytosocial.platform_admin' => [
            'name' => 'Launch Admin',
            'email' => 'admin@paytosocial.test',
            'password' => null,
        ],
    ]);

    expect(fn () => app(PlatformAdminSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'PLATFORM_ADMIN_PASSWORD');
});
