<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class TenantAuthTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private const PASSWORD = 'secret-pass-123';

    public function testLoginByTenantHeaderReturnsTokenAndTenantHappyPath(): void
    {
        $tenant = $this->createTenantWithUser('agent@acme.test');

        $response = $this->withHeader('X-Tenant-ID', (string) $tenant->getTenantKey())
            ->postJson('/api/tenant/auth/login', [
                'email' => 'agent@acme.test',
                'password' => static::PASSWORD,
            ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'tenant' => ['id', 'name', 'status'], 'user' => ['id', 'email', 'roles', 'permissions']])
            ->assertJsonPath('tenant.id', $tenant->getTenantKey())
            ->assertJsonPath('user.email', 'agent@acme.test');
    }

    public function testLoginByTenantDomainHappyPath(): void
    {
        $tenant = $this->createTenantWithUser('agent@acme.test', 'acme.localhost');

        $response = $this->postJson('http://acme.localhost/api/tenant/auth/login', [
            'email' => 'agent@acme.test',
            'password' => static::PASSWORD,
        ]);

        $response->assertOk()
            ->assertJsonPath('tenant.id', $tenant->getTenantKey());
    }

    public function testMeReturnsAuthenticatedUserAndLogoutRevokesTokenHappyPath(): void
    {
        $tenant = $this->createTenantWithUser('agent@acme.test');
        $headers = ['X-Tenant-ID' => (string) $tenant->getTenantKey()];

        $token = $this->withHeaders($headers)
            ->postJson('/api/tenant/auth/login', ['email' => 'agent@acme.test', 'password' => static::PASSWORD])
            ->json('token');

        $authenticated = $headers + ['Authorization' => 'Bearer ' . $token];

        $this->withHeaders($authenticated)
            ->getJson('/api/tenant/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'agent@acme.test');

        $this->withHeaders($authenticated)
            ->postJson('/api/tenant/auth/logout')
            ->assertOk();

        $remainingTokens = $tenant->run(static fn (): int => PersonalAccessToken::query()->count());

        $this->assertSame(0, $remainingTokens);
    }

    public function testLoginWithWrongPasswordIsRejectedSadPath(): void
    {
        $tenant = $this->createTenantWithUser('agent@acme.test');

        $this->withHeader('X-Tenant-ID', (string) $tenant->getTenantKey())
            ->postJson('/api/tenant/auth/login', ['email' => 'agent@acme.test', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function testLoginWithMissingFieldsFailsValidationSadPath(): void
    {
        $tenant = $this->createTenant();

        $this->withHeader('X-Tenant-ID', (string) $tenant->getTenantKey())
            ->postJson('/api/tenant/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function testLoginWithoutTenantIdentifierReturns404SadPath(): void
    {
        $this->postJson('/api/tenant/auth/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->assertNotFound()
            ->assertJsonPath('error', 'TENANT_NOT_FOUND');
    }

    public function testLoginWithUnknownTenantReturns404SadPath(): void
    {
        $this->withHeader('X-Tenant-ID', 'does-not-exist')
            ->postJson('/api/tenant/auth/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->assertNotFound()
            ->assertJsonPath('error', 'TENANT_NOT_FOUND');
    }

    public function testUserOfAnotherTenantCannotLoginSadPath(): void
    {
        $tenantA = $this->createTenantWithUser('only-a@acme.test');
        $tenantB = $this->createTenant();

        $this->withHeader('X-Tenant-ID', (string) $tenantB->getTenantKey())
            ->postJson('/api/tenant/auth/login', ['email' => 'only-a@acme.test', 'password' => static::PASSWORD])
            ->assertUnprocessable();

        $this->assertNotSame($tenantA->getTenantKey(), $tenantB->getTenantKey());
    }

    public function testTokenFromOneTenantIsRejectedByAnotherTenantSadPath(): void
    {
        $tenantA = $this->createTenantWithUser('agent@acme.test');
        $tenantB = $this->createTenantWithUser('agent@acme.test');

        $token = $this->withHeader('X-Tenant-ID', (string) $tenantA->getTenantKey())
            ->postJson('/api/tenant/auth/login', ['email' => 'agent@acme.test', 'password' => static::PASSWORD])
            ->json('token');

        $this->withHeaders([
            'X-Tenant-ID' => (string) $tenantB->getTenantKey(),
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/tenant/auth/me')->assertUnauthorized();
    }

    public function testMeWithoutTokenReturns401SadPath(): void
    {
        $tenant = $this->createTenant();

        $this->withHeader('X-Tenant-ID', (string) $tenant->getTenantKey())
            ->getJson('/api/tenant/auth/me')
            ->assertUnauthorized();
    }

    public function testExpiredTenantCanStillLoginButStaysReadOnlySadPath(): void
    {
        $tenant = $this->createTenantWithUser('agent@acme.test', null, [
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(30),
        ]);
        $headers = ['X-Tenant-ID' => (string) $tenant->getTenantKey()];

        $token = $this->withHeaders($headers)
            ->postJson('/api/tenant/auth/login', ['email' => 'agent@acme.test', 'password' => static::PASSWORD])
            ->assertOk()
            ->json('token');

        $this->withHeaders($headers + ['Authorization' => 'Bearer ' . $token])
            ->postJson('/api/tenant/resources', ['name' => 'blocked'])
            ->assertForbidden()
            ->assertJsonPath('error', 'SUBSCRIPTION_READ_ONLY');
    }

    public function testTenancyIsEndedAfterIdentifiedRequestHappyPath(): void
    {
        $tenant = $this->createTenant();

        $this->withHeader('X-Tenant-ID', (string) $tenant->getTenantKey())
            ->getJson('/api/tenant/profile')
            ->assertOk();

        $this->assertFalse(tenancy()->initialized);
    }

    /**
     * @param array<string, mixed> $tenantAttributes
     */
    private function createTenantWithUser(string $email, ?string $domain = null, array $tenantAttributes = []): Tenant
    {
        $tenant = $this->createTenant($tenantAttributes, $domain);

        $tenant->run(static fn () => User::factory()->create([
            'email' => $email,
            'password' => Hash::make(static::PASSWORD),
        ]));

        return $tenant;
    }
}
