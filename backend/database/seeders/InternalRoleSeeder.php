<?php

namespace Database\Seeders;

use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Enums\InternalRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class InternalRoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = collect(InternalPermission::cases())->mapWithKeys(
            fn (InternalPermission $permission): array => [
                $permission->value => Permission::findOrCreate($permission->value, 'web'),
            ],
        );

        $assignments = [
            InternalRole::SuperAdmin->value => InternalPermission::cases(),
            InternalRole::Support->value => [InternalPermission::PlatformUsersView, InternalPermission::PlatformOperationsView],
            InternalRole::Operations->value => [InternalPermission::PlatformOperationsView, InternalPermission::PlatformOperationsRun],
            InternalRole::Finance->value => [InternalPermission::PlatformBillingView],
        ];

        foreach ($assignments as $roleName => $rolePermissions) {
            Role::findOrCreate($roleName, 'web')->syncPermissions(
                array_map(fn (InternalPermission $permission) => $permissions[$permission->value], $rolePermissions),
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
