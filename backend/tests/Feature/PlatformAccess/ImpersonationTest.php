<?php

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Actions\StopImpersonation;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Enums\InternalRole;
use App\Modules\PlatformAccess\Models\InternalAuditLog;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;
use Database\Seeders\InternalRoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeStripe;
use Tests\TestCase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config([
        'session.driver' => 'database',
        'sanctum.stateful' => ['frontend.test'],
    ]);
    $this->seed(InternalRoleSeeder::class);
});

/** Signs in through Fortify and returns the session id, like the SPA does. */
function signInSession(string $email, string $password = 'correct-password'): string
{
    $login = test()->postJson('/login', ['email' => $email, 'password' => $password])->assertOk();

    return $login->baseRequest->session()->getId();
}

/** The next request carries this session cookie from the first-party frontend, with no cached guard user. */
function onSession(string $sessionId): TestCase
{
    app('auth')->forgetGuards();

    return test()->withCookie((string) config('session.cookie'), $sessionId)
        ->withCredentials()
        ->withHeader('Origin', 'https://frontend.test');
}

function sessionIdOf(TestResponse $response): string
{
    return $response->baseRequest->session()->getId();
}

function superAdmin(): User
{
    $admin = User::factory()->create([
        'name' => 'Ada Admin',
        'email' => 'admin@example.com',
        'password' => 'correct-password',
    ]);
    $admin->assignRole(InternalRole::SuperAdmin);

    return $admin;
}

function customer(): User
{
    return User::factory()->create([
        'name' => 'Cleo Customer',
        'email' => 'customer@example.com',
        'password' => 'customer-password',
    ]);
}

/** Signs the admin in, starts impersonating the customer and returns the impersonating session id. */
function impersonate(User $admin, User $customer): string
{
    $session = signInSession($admin->email);

    $response = onSession($session)
        ->postJson("/api/v1/admin/users/{$customer->id}/impersonate")
        ->assertOk();

    return sessionIdOf($response);
}

describe('starting', function () {
    it('requires authentication', function () {
        $customer = customer();

        $this->postJson("/api/v1/admin/users/{$customer->id}/impersonate")->assertUnauthorized();
    });

    it('forbids an ordinary user', function () {
        $customer = customer();
        User::factory()->create(['email' => 'someone@example.com', 'password' => 'correct-password']);
        $session = signInSession('someone@example.com');

        onSession($session)
            ->postJson("/api/v1/admin/users/{$customer->id}/impersonate")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    });

    it('forbids support staff, who can view users but not impersonate them', function () {
        $customer = customer();
        $support = User::factory()->create(['email' => 'support@example.com', 'password' => 'correct-password']);
        $support->assignRole(InternalRole::Support);
        $session = signInSession('support@example.com');

        onSession($session)
            ->postJson("/api/v1/admin/users/{$customer->id}/impersonate")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
        $this->assertDatabaseCount('internal_audit_logs', 0);
    });

    it('returns 404 for an unknown user', function () {
        superAdmin();
        $session = signInSession('admin@example.com');

        onSession($session)
            ->postJson('/api/v1/admin/users/018f3a7e-7b44-7c3a-9f10-2d8f7c0cb810/impersonate')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
        $this->assertDatabaseCount('internal_audit_logs', 0);
    });

    it('refuses targets that are the admin or staff, without switching or auditing', function (Closure $makeTarget) {
        $admin = superAdmin();
        $target = $makeTarget($admin);
        $session = signInSession('admin@example.com');

        onSession($session)
            ->postJson("/api/v1/admin/users/{$target->id}/impersonate")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        onSession($session)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $admin->id)
            ->assertJsonPath('data.impersonator', null);
        $this->assertDatabaseCount('internal_audit_logs', 0);
    })->with([
        'themselves' => [fn (User $admin): User => $admin],
        'a user with an internal role' => [fn (): User => User::factory()->create()->assignRole(InternalRole::Support)],
        'a user with a direct platform permission' => [fn (): User => User::factory()->create()
            ->givePermissionTo(Permission::findByName(InternalPermission::PlatformBillingView->value, 'web'))],
    ]);

    it('switches the session to the customer and reports the admin as the impersonator', function () {
        $admin = superAdmin();
        $customer = customer();
        $session = signInSession('admin@example.com');

        $response = onSession($session)
            ->postJson("/api/v1/admin/users/{$customer->id}/impersonate")
            ->assertOk()
            ->assertExactJson(['data' => ['impersonating' => [
                'id' => $customer->id,
                'name' => 'Cleo Customer',
                'email' => 'customer@example.com',
            ]]]);

        onSession(sessionIdOf($response))->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.email', 'customer@example.com')
            ->assertJsonPath('data.platform_permissions', [])
            ->assertJsonPath('data.impersonator', [
                'id' => $admin->id,
                'name' => 'Ada Admin',
                'email' => 'admin@example.com',
            ]);
    });

    it('regenerates the session id', function () {
        superAdmin();
        $customer = customer();
        $session = signInSession('admin@example.com');

        $response = onSession($session)
            ->postJson("/api/v1/admin/users/{$customer->id}/impersonate")
            ->assertOk();

        expect(sessionIdOf($response))->not->toBe($session);
    });

    it('acts as the customer, who cannot use staff tools', function () {
        $session = impersonate(superAdmin(), customer());

        onSession($session)->getJson('/api/v1/admin/users')->assertForbidden();
    });

    it('cannot be started again from an impersonating session', function () {
        $session = impersonate(superAdmin(), customer());
        $other = User::factory()->create();

        onSession($session)
            ->postJson("/api/v1/admin/users/{$other->id}/impersonate")
            ->assertForbidden();
        $this->assertDatabaseCount('internal_audit_logs', 1);
    });

    it('audits the start with the admin as actor', function () {
        $admin = superAdmin();
        $customer = customer();
        $session = signInSession('admin@example.com');

        $response = onSession($session)
            ->postJson("/api/v1/admin/users/{$customer->id}/impersonate")
            ->assertOk();

        $audit = InternalAuditLog::sole();
        expect($audit->actor_id)->toBe($admin->id)
            ->and($audit->capability)->toBe('platform.users.impersonate')
            ->and($audit->target_type)->toBe('user')
            ->and($audit->target_id)->toBe($customer->id)
            ->and($audit->after)->toBe(['event' => 'started'])
            ->and($audit->request_id)->not->toBeNull()
            ->and($audit->request_id)->toBe($response->headers->get('X-Request-ID'));
    });
});

describe('stopping', function () {
    it('returns 409 when the session is not impersonating, and keeps the user', function () {
        $admin = superAdmin();
        $session = signInSession('admin@example.com');

        onSession($session)
            ->deleteJson('/api/v1/admin/impersonation')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'NOT_IMPERSONATING');

        onSession($session)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $admin->id);
        $this->assertDatabaseCount('internal_audit_logs', 0);
    });

    it('returns the session to the admin with a new session id', function () {
        $admin = superAdmin();
        $session = impersonate($admin, customer());

        $response = onSession($session)->deleteJson('/api/v1/admin/impersonation')->assertNoContent();
        $restored = sessionIdOf($response);

        expect($restored)->not->toBe($session);
        $permissions = onSession($restored)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $admin->id)
            ->assertJsonPath('data.email', 'admin@example.com')
            ->assertJsonPath('data.impersonator', null)
            ->json('data.platform_permissions');
        expect($permissions)->toContain('platform.users.impersonate', 'platform.users.view');
    });

    it('audits the stop with the admin as actor and the customer as target', function () {
        $admin = superAdmin();
        $customer = customer();
        $session = impersonate($admin, $customer);

        onSession($session)->deleteJson('/api/v1/admin/impersonation')->assertNoContent();

        $audit = InternalAuditLog::query()->where('after->event', 'stopped')->sole();
        expect($audit->actor_id)->toBe($admin->id)
            ->and($audit->capability)->toBe('platform.users.impersonate')
            ->and($audit->target_type)->toBe('user')
            ->and($audit->target_id)->toBe($customer->id)
            ->and($audit->after)->toBe(['event' => 'stopped'])
            ->and($audit->request_id)->not->toBeNull();
        $this->assertDatabaseCount('internal_audit_logs', 2);
    });

    it('works after the admin loses the impersonate permission', function () {
        $admin = superAdmin();
        $session = impersonate($admin, customer());
        $admin->syncRoles([]);

        $response = onSession($session)->deleteJson('/api/v1/admin/impersonation')->assertNoContent();

        onSession(sessionIdOf($response))->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $admin->id);
    });

});

describe('revoking the admin', function () {
    it('ends the impersonation when the admin password changes', function () {
        $admin = superAdmin();
        $session = impersonate($admin, customer());
        $admin->update(['password' => 'rotated-password']);

        onSession($session)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseMissing('sessions', ['id' => $session]);
    });

    it('refuses stop when the admin password changed, without signing the admin back in', function () {
        $admin = superAdmin();
        $session = impersonate($admin, customer());
        $admin->update(['password' => 'rotated-password']);

        $stop = onSession($session)->deleteJson('/api/v1/admin/impersonation')->assertUnauthorized();

        onSession(sessionIdOf($stop))->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseMissing('internal_audit_logs', ['after->event' => 'stopped']);
    });

    it('ends the impersonation when the admin loses the impersonate permission', function () {
        $admin = superAdmin();
        $session = impersonate($admin, customer());
        $admin->syncRoles([]);

        onSession($session)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseMissing('sessions', ['id' => $session]);
    });

    it('ends the impersonation when the admin account no longer exists', function () {
        $admin = superAdmin();
        $session = impersonate($admin, customer());
        $admin->delete();

        onSession($session)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseMissing('sessions', ['id' => $session]);
    });

    it('refuses stop when the admin account no longer exists', function () {
        $admin = superAdmin();
        $session = impersonate($admin, customer());
        $admin->delete();

        $stop = onSession($session)->deleteJson('/api/v1/admin/impersonation')->assertUnauthorized();

        onSession(sessionIdOf($stop))->getJson('/api/v1/me')->assertUnauthorized();
    });

    it('ends the impersonation on Fortify routes too', function () {
        $admin = superAdmin();
        $customer = customer();
        $session = impersonate($admin, $customer);
        $admin->update(['password' => 'rotated-password']);

        onSession($session)->putJson('/user/profile-information', [
            'name' => 'Taken Over',
            'email' => 'customer@example.com',
        ])->assertUnauthorized();

        expect($customer->fresh()->name)->toBe('Cleo Customer');
        $this->assertDatabaseMissing('sessions', ['id' => $session]);
    });

    it('does not return an admin whose credentials no longer match the session', function () {
        $admin = superAdmin();
        $customer = customer();
        $stop = app(StopImpersonation::class);
        $fingerprint = app(SessionImpersonator::class)->fingerprint($admin);
        $admin->update(['password' => 'rotated-password']);

        expect($stop->execute($admin->id, $fingerprint, $customer, 'req_test'))->toBeNull()
            ->and($stop->execute('018f3a7e-7b44-7c3a-9f10-2d8f7c0cb810', $fingerprint, $customer, 'req_test'))->toBeNull()
            ->and($stop->execute($admin->id, null, $customer, 'req_test'))->toBeNull();
        $this->assertDatabaseCount('internal_audit_logs', 0);
    });
});

describe('restricted while impersonating', function () {
    it('blocks account deletion', function () {
        $customer = customer();
        $session = impersonate(superAdmin(), $customer);

        onSession($session)
            ->deleteJson('/api/v1/me', ['password' => 'customer-password'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'IMPERSONATION_RESTRICTED');

        $this->assertModelExists($customer);
    });

    it('blocks billing changes', function (string $path) {
        $stripe = FakeStripe::install();
        $session = impersonate(superAdmin(), customer());

        try {
            onSession($session)
                ->postJson($path)
                ->assertForbidden()
                ->assertJsonPath('error.code', 'IMPERSONATION_RESTRICTED');
        } finally {
            FakeStripe::uninstall();
        }

        expect($stripe->requests)->toBe([]);
    })->with([
        'checkout' => ['/api/v1/billing/checkout'],
        'portal' => ['/api/v1/billing/portal'],
    ]);

    it('blocks password changes', function () {
        $customer = customer();
        $hash = $customer->password;
        $session = impersonate(superAdmin(), $customer);

        onSession($session)->putJson('/user/password', [
            'current_password' => 'customer-password',
            'password' => 'taken-over-password-123',
            'password_confirmation' => 'taken-over-password-123',
        ])->assertForbidden();

        expect($customer->fresh()->password)->toBe($hash)
            ->and(Hash::check('customer-password', $customer->fresh()->password))->toBeTrue();
    });

    it('blocks profile and email changes', function () {
        $customer = customer();
        $session = impersonate(superAdmin(), $customer);

        onSession($session)->putJson('/user/profile-information', [
            'name' => 'Taken Over',
            'email' => 'attacker@example.com',
        ])->assertForbidden();

        expect($customer->fresh()->email)->toBe('customer@example.com')
            ->and($customer->fresh()->name)->toBe('Cleo Customer');
    });

    it('still lets the customer session read normally', function () {
        $customer = customer();
        $session = impersonate(superAdmin(), $customer);

        onSession($session)->getJson('/api/v1/me/preferences')->assertOk();
    });
});

describe('outside impersonation', function () {
    it('does not block password or profile changes', function () {
        $customer = customer();
        $session = signInSession('customer@example.com', 'customer-password');

        onSession($session)->putJson('/user/profile-information', [
            'name' => 'Cleo Renamed',
            'email' => 'customer@example.com',
        ])->assertOk();

        expect($customer->fresh()->name)->toBe('Cleo Renamed');
    });
});
