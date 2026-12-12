<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Root seeder executed inside every tenant schema right after it is created.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TenantRolesAndPermissionsSeeder::class);
    }
}
