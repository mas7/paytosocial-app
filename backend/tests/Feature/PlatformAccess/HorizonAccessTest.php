<?php

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

uses(LazilyRefreshDatabase::class);

it('opens the Horizon dashboard only to people who run platform operations', function () {
    Permission::findOrCreate(InternalPermission::PlatformOperationsRun->value, 'web');
    $operator = User::factory()->create();
    $operator->givePermissionTo(InternalPermission::PlatformOperationsRun);

    expect(Gate::forUser($operator)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser(User::factory()->create())->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::allows('viewHorizon'))->toBeFalse();
});
