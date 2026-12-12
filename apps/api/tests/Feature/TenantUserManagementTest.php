<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Tests\Concerns\InteractsWithTenantSchemas;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TenantUserManagementTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    private function tokenFor(UserRole $role, ?Tenant $tenant = null): string
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static function () use ($role): string {
            $user = User::factory()->create(['email' => $role->value . '-' . bin2hex(random_bytes(3)) . '@acme.test']);
            $user->assignRole($role->value);

            return $user->createToken('test')->plainTextToken;
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    private function api(string $method, string $uri, ?string $token, array $data = [], ?Tenant $tenant = null): \Illuminate\Testing\TestResponse
    {
        $tenant ??= $this->tenant;
        $headers = ['X-Tenant-ID' => (string) $tenant->getTenantKey()];

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return $this->withHeaders($headers)->json($method, '/api/tenant/' . $uri, $data);
    }

    public function testAdminListsCreatesUpdatesAndDeletesUsersHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $created = $this->api('POST', 'users', $token, [
            'name' => 'New Agent',
            'email' => 'new.agent@acme.test',
            'password' => 'secret-pass-123',
            'role' => 'agent',
        ]);

        $created->assertCreated()->assertJsonPath('data.roles', ['agent']);
        $userId = $created->json('data.id');

        $this->api('GET', 'users?role=agent', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->api('PUT', 'users/' . $userId, $token, ['role' => 'technician'])
            ->assertOk()
            ->assertJsonPath('data.roles', ['technician']);

        $this->api('GET', 'users/' . $userId, $token)->assertOk()->assertJsonPath('data.email', 'new.agent@acme.test');

        $this->api('DELETE', 'users/' . $userId, $token)->assertOk();
        $this->api('GET', 'users/' . $userId, $token)->assertNotFound();
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'agent' => [UserRole::AGENT],
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function testNonAdminRolesAreForbiddenSadPath(UserRole $role): void
    {
        $token = $this->tokenFor($role);

        $this->api('GET', 'users', $token)->assertForbidden();
        $this->api('POST', 'users', $token, [
            'name' => 'X', 'email' => 'x@acme.test', 'password' => 'secret-pass-123', 'role' => 'admin',
        ])->assertForbidden();
    }

    public function testUnauthenticatedRequestIsRejectedSadPath(): void
    {
        $this->api('GET', 'users', null)->assertUnauthorized();
    }

    public function testCreateValidatesPayloadSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'users', $token, ['name' => '', 'email' => 'nope', 'password' => '123', 'role' => 'root'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);
    }

    public function testDuplicateEmailInSameTenantIsRejectedButAllowedInAnotherSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $payload = ['name' => 'Dup', 'email' => 'dup@acme.test', 'password' => 'secret-pass-123', 'role' => 'client'];

        $this->api('POST', 'users', $token, $payload)->assertCreated();
        $this->api('POST', 'users', $token, $payload)->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);

        $this->api('POST', 'users', $otherToken, $payload, $other)->assertCreated();
    }

    public function testAdminCannotDeleteSelfNorDemoteLastAdminSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $adminId = $this->api('GET', 'auth/me', $token)->json('user.id');

        $this->api('DELETE', 'users/' . $adminId, $token)->assertForbidden();

        $this->api('PUT', 'users/' . $adminId, $token, ['role' => 'agent'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    public function testLastAdminCanBeDemotedWhenAnotherAdminExistsHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->tokenFor(UserRole::ADMIN);
        $adminId = $this->api('GET', 'auth/me', $token)->json('user.id');

        $this->api('PUT', 'users/' . $adminId, $token, ['role' => 'agent'])->assertOk();
    }

    public function testTokenOfAnotherTenantCannotManageUsersSadPath(): void
    {
        $other = $this->createTenant();
        $foreignToken = $this->tokenFor(UserRole::ADMIN, $other);

        $this->api('GET', 'users', $foreignToken)->assertUnauthorized();
    }

    public function testUnknownUserReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'users/999999', $token)->assertNotFound();
    }

    public function testExpiredTenantCannotWriteUsersSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);

        $this->api('POST', 'users', $token, [
            'name' => 'X', 'email' => 'x@acme.test', 'password' => 'secret-pass-123', 'role' => 'client',
        ], $expired)->assertForbidden();
    }
}
