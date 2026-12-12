<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TenantPermission;
use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the tenant roles and permissions. Idempotent: safe to run many times.
 */
class TenantRolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (TenantPermission::values() as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        foreach (UserRole::cases() as $userRole) {
            $role = Role::findOrCreate($userRole->value, 'web');

            $role->syncPermissions(array_map(
                static fn (TenantPermission $permission): string => $permission->value,
                $userRole->permissions(),
            ));
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
