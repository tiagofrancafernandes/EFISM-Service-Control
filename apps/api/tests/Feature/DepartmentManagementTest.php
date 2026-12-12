<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Domain\DepartmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    public function testAdminCreatesShowsUpdatesAndDeletesDepartmentHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $created = $this->api('POST', 'departments', $token, ['name' => 'Customer Support', 'email' => 'support@acme.test']);

        $created->assertCreated()
            ->assertJsonPath('data.slug', 'customer-support')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_default', false);

        $id = $created->json('data.id');

        $this->api('GET', 'departments/' . $id, $token)->assertOk()->assertJsonPath('data.user_ids', []);

        $this->api('PUT', 'departments/' . $id, $token, ['name' => 'Support', 'slug' => 'support'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'support');

        $this->api('DELETE', 'departments/' . $id, $token)->assertOk();
        $this->api('GET', 'departments/' . $id, $token)->assertNotFound();
    }

    public function testListIsPaginatedAndSearchableHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->tenant->run(static function (): void {
            Department::factory()->create(['name' => 'IT', 'slug' => 'it']);
            Department::factory()->create(['name' => 'Maintenance', 'slug' => 'maintenance', 'is_active' => false]);
            Department::factory()->create(['name' => 'Finance', 'slug' => 'finance']);
        });

        $this->api('GET', 'departments?per_page=2', $token)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);

        $this->api('GET', 'departments?search=maint', $token)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'departments?is_active=1', $token)->assertOk()->assertJsonCount(2, 'data');
    }

    public function testDefaultDepartmentIsUniqueAndSwitchesHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $firstId = $this->api('POST', 'departments', $token, ['name' => 'IT', 'is_default' => true])
            ->assertCreated()
            ->assertJsonPath('data.is_default', true)
            ->json('data.id');

        $secondId = $this->api('POST', 'departments', $token, ['name' => 'Support', 'is_default' => true])
            ->assertCreated()
            ->json('data.id');

        $this->api('GET', 'departments/' . $firstId, $token)->assertJsonPath('data.is_default', false);

        $this->api('PUT', 'departments/' . $firstId, $token, ['is_default' => true])
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->api('GET', 'departments/' . $secondId, $token)->assertJsonPath('data.is_default', false);

        $defaultSlug = $this->tenant->run(static fn (): ?string => DepartmentService::defaultDepartment()?->slug);
        $this->assertSame('it', $defaultSlug);
    }

    public function testDefaultDepartmentRulesSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'departments', $token, ['name' => 'Inactive', 'is_default' => true, 'is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active']);

        $id = $this->api('POST', 'departments', $token, ['name' => 'IT', 'is_default' => true])->json('data.id');

        $this->api('PUT', 'departments/' . $id, $token, ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active']);

        $this->api('PUT', 'departments/' . $id, $token, ['is_default' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        $this->api('DELETE', 'departments/' . $id, $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department']);
    }

    public function testNoDefaultDepartmentResolvesToNull(): void
    {
        $this->tenant->run(function (): void {
            Department::factory()->create(['slug' => 'support']);

            $this->assertNull(DepartmentService::defaultDepartment());
        });
    }

    public function testInactiveDefaultIsNotResolvedAsDefault(): void
    {
        $this->tenant->run(function (): void {
            Department::factory()->create(['slug' => 'legacy', 'is_default' => true, 'is_active' => false]);

            $this->assertNull(DepartmentService::defaultDepartment());
        });
    }

    public function testAgentSeesOnlyOwnDepartmentsAndCannotWriteSadPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $token = $this->tokenOf($agent);

        [$mine, $other] = $this->tenant->run(static function () use ($agent): array {
            $mine = Department::factory()->create(['slug' => 'mine']);
            $other = Department::factory()->create(['slug' => 'other']);
            $agent->departments()->attach($mine->id);

            return [$mine->id, $other->id];
        });

        $this->api('GET', 'departments', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine);

        $this->api('GET', 'departments/' . $mine, $token)->assertOk();
        $this->api('GET', 'departments/' . $other, $token)->assertForbidden();

        $this->api('POST', 'departments', $token, ['name' => 'X'])->assertForbidden();
        $this->api('PUT', 'departments/' . $mine, $token, ['name' => 'X'])->assertForbidden();
        $this->api('DELETE', 'departments/' . $mine, $token)->assertForbidden();
        $this->api('PUT', 'departments/' . $mine . '/users', $token, ['user_ids' => []])->assertForbidden();
    }

    public function testTechnicianSeesOnlyOwnDepartments(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $token = $this->tokenOf($technician);

        $this->tenant->run(static function () use ($technician): void {
            $technician->departments()->attach(Department::factory()->create(['slug' => 'mine'])->id);
            Department::factory()->create(['slug' => 'other']);
        });

        $this->api('GET', 'departments', $token)->assertOk()->assertJsonCount(1, 'data');
    }

    public function testClientHasNoDepartmentAccessSadPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);

        $this->api('GET', 'departments', $token)->assertForbidden();
        $this->api('POST', 'departments', $token, ['name' => 'X'])->assertForbidden();
    }

    public function testUnauthenticatedRequestIsRejectedSadPath(): void
    {
        $this->api('GET', 'departments', null)->assertUnauthorized();
        $this->api('POST', 'departments', null, ['name' => 'X'])->assertUnauthorized();
    }

    public function testCreateValidatesPayloadSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'departments', $token, ['name' => '', 'email' => 'nope', 'slug' => 'Not A Slug'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'slug']);
    }

    public function testDuplicateSlugIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'departments', $token, ['name' => 'IT'])->assertCreated();

        $this->api('POST', 'departments', $token, ['name' => 'It'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function testUnknownDepartmentReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'departments/999999', $token)->assertNotFound();
        $this->api('DELETE', 'departments/999999', $token)->assertNotFound();
    }

    public function testDepartmentWithLinkedTicketsCannotBeDeletedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $departmentId = $this->tenant->run(static fn (): int => Department::factory()->create()->id);

        $this->tenant->run(static function () use ($departmentId): void {
            Schema::create('tickets', static function ($table): void {
                $table->id();
                $table->unsignedBigInteger('department_id')->nullable();
            });

            DB::table('tickets')->insert(['department_id' => $departmentId]);
        });

        $this->api('DELETE', 'departments/' . $departmentId, $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department']);

        $this->tenant->run(static function (): void {
            DB::table('tickets')->delete();
        });

        $this->api('DELETE', 'departments/' . $departmentId, $token)->assertOk();
    }

    public function testAdminSyncsDepartmentStaffHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $agent = $this->userFor(UserRole::AGENT);
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $departmentId = $this->tenant->run(static fn (): int => Department::factory()->create()->id);

        $this->api('PUT', 'departments/' . $departmentId . '/users', $token, ['user_ids' => [$agent->id, $technician->id]])
            ->assertOk()
            ->assertJsonCount(2, 'data.user_ids');

        $this->api('PUT', 'departments/' . $departmentId . '/users', $token, ['user_ids' => [$agent->id]])
            ->assertOk()
            ->assertJsonPath('data.user_ids', [$agent->id]);

        $this->api('PUT', 'departments/' . $departmentId . '/users', $token, ['user_ids' => []])
            ->assertOk()
            ->assertJsonPath('data.user_ids', []);
    }

    public function testClientsCannotBeAssignedToDepartmentsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $client = $this->userFor(UserRole::CLIENT);
        $departmentId = $this->tenant->run(static fn (): int => Department::factory()->create()->id);

        $this->api('PUT', 'departments/' . $departmentId . '/users', $token, ['user_ids' => [$client->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_ids']);
    }

    public function testSyncValidatesUserIdsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $departmentId = $this->tenant->run(static fn (): int => Department::factory()->create()->id);

        $this->api('PUT', 'departments/' . $departmentId . '/users', $token, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_ids']);

        $this->api('PUT', 'departments/' . $departmentId . '/users', $token, ['user_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_ids.0']);
    }

    public function testDepartmentsAreIsolatedBetweenTenantsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);

        $id = $this->api('POST', 'departments', $token, ['name' => 'IT'])->json('data.id');

        $this->api('GET', 'departments', $otherToken, [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'departments/' . $id, $otherToken, [], $other)->assertNotFound();
        $this->api('POST', 'departments', $otherToken, ['name' => 'IT'], $other)->assertCreated();
        $this->api('GET', 'departments', $otherToken)->assertUnauthorized();
    }

    public function testExpiredTenantCannotWriteDepartmentsSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);

        $this->api('POST', 'departments', $token, ['name' => 'IT'], $expired)->assertForbidden();
    }

    /**
     * @return array<string, array{string, UserRole, bool}>
     */
    public static function userAssignmentCases(): array
    {
        return [
            'department_ids for agent' => ['department_ids', UserRole::AGENT, true],
            'department_ids for client' => ['department_ids', UserRole::CLIENT, false],
            'customer_id for client' => ['customer_id', UserRole::CLIENT, true],
            'customer_id for agent' => ['customer_id', UserRole::AGENT, false],
        ];
    }

    #[DataProvider('userAssignmentCases')]
    public function testUserCreationAssignmentRules(string $field, UserRole $role, bool $allowed): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $value = $this->tenant->run(static function () use ($field): array|int {
            if ($field === 'customer_id') {
                return Customer::factory()->create()->id;
            }

            return [Department::factory()->create()->id];
        });

        $response = $this->api('POST', 'users', $token, [
            'name' => 'Staff',
            'email' => 'staff@acme.test',
            'password' => 'secret-pass-123',
            'role' => $role->value,
            $field => $value,
        ]);

        if ($allowed) {
            $response->assertCreated();

            return;
        }

        $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    public function testClientIsLinkedToCustomerAndExposedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customerId = $this->tenant->run(static fn (): int => Customer::factory()->create()->id);

        $created = $this->api('POST', 'users', $token, [
            'name' => 'Client User',
            'email' => 'client@acme.test',
            'password' => 'secret-pass-123',
            'role' => 'client',
            'customer_id' => $customerId,
        ]);

        $created->assertCreated()->assertJsonPath('data.customer_id', $customerId);

        $userId = $created->json('data.id');

        $this->api('PUT', 'users/' . $userId, $token, ['customer_id' => null])
            ->assertOk()
            ->assertJsonPath('data.customer_id', null);

        $this->api('PUT', 'users/' . $userId, $token, ['customer_id' => $customerId])
            ->assertOk()
            ->assertJsonPath('data.customer_id', $customerId);

        // Switching to a staff role drops the customer link.
        $this->api('PUT', 'users/' . $userId, $token, ['role' => 'agent'])
            ->assertOk()
            ->assertJsonPath('data.customer_id', null);
    }

    public function testCustomerIdMustExistSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'users', $token, [
            'name' => 'Client User',
            'email' => 'client@acme.test',
            'password' => 'secret-pass-123',
            'role' => 'client',
            'customer_id' => 999999,
        ])->assertUnprocessable()->assertJsonValidationErrors(['customer_id']);
    }

    public function testStaffDepartmentsAreAssignedViaUserEndpointHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        [$first, $second] = $this->tenant->run(static fn (): array => [
            Department::factory()->create()->id,
            Department::factory()->create()->id,
        ]);

        $created = $this->api('POST', 'users', $token, [
            'name' => 'Agent',
            'email' => 'agent.dept@acme.test',
            'password' => 'secret-pass-123',
            'role' => 'agent',
            'department_ids' => [$first, $second],
        ]);

        $created->assertCreated()->assertJsonCount(2, 'data.department_ids');

        $this->api('PUT', 'users/' . $created->json('data.id'), $token, ['department_ids' => [$second]])
            ->assertOk()
            ->assertJsonPath('data.department_ids', [$second]);

        // Becoming a client drops department assignments.
        $this->api('PUT', 'users/' . $created->json('data.id'), $token, ['role' => 'client'])
            ->assertOk()
            ->assertJsonPath('data.department_ids', []);
    }

    public function testDeletingCustomerUnlinksClientUsers(): void
    {
        $adminToken = $this->tokenFor(UserRole::ADMIN);
        $customerId = $this->tenant->run(static fn (): int => Customer::factory()->create()->id);

        $clientId = $this->api('POST', 'users', $adminToken, [
            'name' => 'Client User',
            'email' => 'client@acme.test',
            'password' => 'secret-pass-123',
            'role' => 'client',
            'customer_id' => $customerId,
        ])->json('data.id');

        $this->api('DELETE', 'customers/' . $customerId, $adminToken)->assertOk();

        $this->assertNull($this->tenant->run(static fn (): ?int => User::query()->find($clientId)?->customer_id));
    }
}
