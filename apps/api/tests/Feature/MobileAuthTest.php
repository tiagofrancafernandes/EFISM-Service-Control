<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class MobileAuthTest extends TestCase
{
    use InteractsWithTenantSchemas;

    public function testMobileLoginSucceedsWithTenantIdAndReturnsPermissions(): void
    {
        $tenant = $this->createTenant(['name' => 'Acme Corp']);

        $tenant->run(static function (): void {
            $permission = Permission::create(['name' => 'service_orders.view', 'guard_name' => 'web']);
            $user = User::factory()->create([
                'email' => 'tech@acme.com',
                'password' => Hash::make('secret123'),
            ]);
            $user->givePermissionTo($permission);
        });

        $response = $this->postJson('/api/mobile/login', [
            'tenant_identifier' => $tenant->getTenantKey(),
            'email' => 'tech@acme.com',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'tenant', 'user' => ['id', 'name', 'email', 'roles', 'permissions']])
            ->assertJsonPath('tenant.id', $tenant->getTenantKey())
            ->assertJsonPath('user.permissions.0', 'service_orders.view');
    }

    public function testMobileLoginSucceedsWithTenantDomain(): void
    {
        $tenant = $this->createTenant(['name' => 'Beta Ltda'], 'beta.efism.app');

        $tenant->run(static fn () => User::factory()->create([
            'email' => 'user@beta.com',
            'password' => Hash::make('secret123'),
        ]));

        $response = $this->postJson('/api/mobile/login', [
            'tenant_identifier' => 'beta.efism.app',
            'email' => 'user@beta.com',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonPath('tenant.id', $tenant->getTenantKey());
    }

    public function testMobileTokenWorksOnMeAndLogoutWithTenantHeaderHappyPath(): void
    {
        $tenant = $this->createTenant();

        $tenant->run(static fn () => User::factory()->create([
            'email' => 'tech@acme.com',
            'password' => Hash::make('secret123'),
        ]));

        $token = $this->postJson('/api/mobile/login', [
            'tenant_identifier' => $tenant->getTenantKey(),
            'email' => 'tech@acme.com',
            'password' => 'secret123',
        ])->json('token');

        $headers = [
            'X-Tenant-ID' => (string) $tenant->getTenantKey(),
            'Authorization' => 'Bearer ' . $token,
        ];

        $this->withHeaders($headers)->getJson('/api/mobile/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'tech@acme.com');

        $this->withHeaders($headers)->postJson('/api/mobile/logout')->assertOk();
    }

    public function testMobileMeWithoutTenantHeaderReturns404SadPath(): void
    {
        $tenant = $this->createTenant();

        $tenant->run(static fn () => User::factory()->create([
            'email' => 'tech@acme.com',
            'password' => Hash::make('secret123'),
        ]));

        $token = $this->postJson('/api/mobile/login', [
            'tenant_identifier' => $tenant->getTenantKey(),
            'email' => 'tech@acme.com',
            'password' => 'secret123',
        ])->json('token');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mobile/me')
            ->assertNotFound();
    }

    public function testMobileLoginFailsWhenTenantNotFound(): void
    {
        $response = $this->postJson('/api/mobile/login', [
            'tenant_identifier' => 'non-existent-tenant',
            'email' => 'user@acme.com',
            'password' => 'secret123',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['tenant_identifier']);
    }

    public function testMobileLoginFailsWithInvalidCredentials(): void
    {
        $tenant = $this->createTenant();

        $tenant->run(static fn () => User::factory()->create([
            'email' => 'user@acme.com',
            'password' => Hash::make('secret123'),
        ]));

        $response = $this->postJson('/api/mobile/login', [
            'tenant_identifier' => $tenant->getTenantKey(),
            'email' => 'user@acme.com',
            'password' => 'wrong-password',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }
}
