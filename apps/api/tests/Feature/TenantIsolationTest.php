<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use InteractsWithTenantSchemas;

    public function testCreatingTenantProvisionsSchemaWithTenantTablesHappyPath(): void
    {
        $tenant = $this->createTenant();

        $schemaExists = DB::selectOne(
            'select count(*) as total from information_schema.schemata where schema_name = ?',
            ['tenant' . $tenant->getTenantKey()],
        );

        $this->assertSame(1, (int) $schemaExists->total);

        $tenant->run(function (): void {
            $this->assertTrue(Schema::hasTable('users'));
            $this->assertTrue(Schema::hasTable('roles'));
            $this->assertTrue(Schema::hasTable('personal_access_tokens'));
        });
    }

    public function testTenantSchemaIsSeededWithBaseRolesHappyPath(): void
    {
        $tenant = $this->createTenant();

        $roles = $tenant->run(static fn (): array => Role::query()->pluck('name')->sort()->values()->all());

        $this->assertSame(['admin', 'agent', 'client', 'technician'], $roles);
    }

    public function testUsersOfOneTenantAreInvisibleToAnotherTenantHappyPath(): void
    {
        $tenantA = $this->createTenant();
        $tenantB = $this->createTenant();

        $tenantA->run(static fn () => User::factory()->create(['email' => 'only-a@example.com']));

        $visibleInA = $tenantA->run(static fn (): int => User::query()->where('email', 'only-a@example.com')->count());
        $visibleInB = $tenantB->run(static fn (): int => User::query()->where('email', 'only-a@example.com')->count());

        $this->assertSame(1, $visibleInA);
        $this->assertSame(0, $visibleInB);
    }

    public function testSameEmailCanExistInTwoTenantsHappyPath(): void
    {
        $tenantA = $this->createTenant();
        $tenantB = $this->createTenant();

        $tenantA->run(static fn () => User::factory()->create(['email' => 'shared@example.com']));
        $tenantB->run(static fn () => User::factory()->create(['email' => 'shared@example.com']));

        $this->assertSame(1, $tenantA->run(static fn (): int => User::query()->count()));
        $this->assertSame(1, $tenantB->run(static fn (): int => User::query()->count()));
    }

    public function testTenantUsersDoNotLeakIntoCentralUsersSadPath(): void
    {
        $centralBefore = User::query()->count();
        $tenant = $this->createTenant();

        $tenant->run(static fn () => User::factory()->create(['email' => 'tenant-only@example.com']));

        $this->assertSame($centralBefore, User::query()->count());
        $this->assertFalse(User::query()->where('email', 'tenant-only@example.com')->exists());
    }

    public function testDuplicateEmailInsideSameTenantIsRejectedSadPath(): void
    {
        $tenant = $this->createTenant();

        $tenant->run(static fn () => User::factory()->create(['email' => 'dup@example.com']));

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        $tenant->run(static fn () => User::factory()->create(['email' => 'dup@example.com']));
    }

    public function testDeletingTenantDropsItsSchemaHappyPath(): void
    {
        $tenant = $this->createTenant();
        $schemaName = 'tenant' . $tenant->getTenantKey();

        $tenant->delete();

        $schemaExists = DB::selectOne(
            'select count(*) as total from information_schema.schemata where schema_name = ?',
            [$schemaName],
        );

        $this->assertSame(0, (int) $schemaExists->total);

        $this->provisionedTenants = [];
    }
}
