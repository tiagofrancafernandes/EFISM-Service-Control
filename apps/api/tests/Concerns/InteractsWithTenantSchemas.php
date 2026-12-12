<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Provisions real PostgreSQL tenant schemas inside tests.
 *
 * Schema creation runs on a second connection, so the usual wrapping transaction of
 * RefreshDatabase cannot be used: tenants created here are deleted (schema dropped) on teardown.
 */
trait InteractsWithTenantSchemas
{
    use RefreshDatabase {
        beginDatabaseTransaction as protected beginRefreshDatabaseTransaction;
    }

    /**
     * @var list<Tenant>
     */
    protected array $provisionedTenants = [];

    public function beginDatabaseTransaction(): void
    {
        // Intentionally empty: see trait documentation.
    }

    protected function setUpInteractsWithTenantSchemas(): void
    {
        config(['tenancy.provision_schema' => true]);

        $this->beforeApplicationDestroyed(function (): void {
            $this->dropProvisionedTenants();
        });
    }

    /**
     * @param array<string, mixed> $attributes
     */
    protected function createTenant(array $attributes = [], ?string $domain = null): Tenant
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::query()->create(array_merge([
            'id' => 't' . bin2hex(random_bytes(4)),
            'name' => 'Test Tenant',
            'status' => TenantStatus::ACTIVE,
            'paid_until' => now()->utc()->addMonth(),
        ], $attributes));

        $this->provisionedTenants[] = $tenant;

        if ($domain !== null) {
            $tenant->domains()->create(['domain' => $domain]);
        }

        return $tenant;
    }

    protected function dropProvisionedTenants(): void
    {
        tenancy()->end();

        // Also removes tenants created indirectly (e.g. by seeders); the test database is dedicated.
        Tenant::query()->get()->each(static fn (Tenant $tenant): ?bool => $tenant->delete());

        $this->provisionedTenants = [];

        $this->truncateCentralTables();
    }

    /**
     * Without the wrapping transaction, central rows (users, roles, plans...) would leak into other tests.
     */
    protected function truncateCentralTables(): void
    {
        $tables = DB::table('pg_tables')
            ->where('schemaname', DB::raw('current_schema()'))
            ->where('tablename', '<>', 'migrations')
            ->pluck('tablename')
            ->map(static fn (string $table): string => '"' . $table . '"')
            ->all();

        if ($tables === []) {
            return;
        }

        DB::statement('TRUNCATE TABLE ' . implode(', ', $tables) . ' RESTART IDENTITY CASCADE');
    }
}
