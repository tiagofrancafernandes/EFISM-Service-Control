<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Root seeder executed inside every tenant schema right after it is created.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['tenant-admin', 'tenant-user'] as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }
    }
}
