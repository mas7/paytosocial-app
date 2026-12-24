<?php

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(LazilyRefreshDatabase::class);

it('denies the operations probe to an ordinary user', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/admin/operations/probe')
        ->assertForbidden();
});

it('keeps operations and user-directory permissions independent', function () {
    $operator = User::factory()->create();
    Permission::findOrCreate(InternalPermission::PlatformOperationsRun->value, 'web');
    $operator->givePermissionTo(InternalPermission::PlatformOperationsRun);

    $this->actingAs($operator)
        ->postJson('/api/v1/admin/operations/probe')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok');
    $this->getJson('/api/v1/admin/users')->assertForbidden();
});
