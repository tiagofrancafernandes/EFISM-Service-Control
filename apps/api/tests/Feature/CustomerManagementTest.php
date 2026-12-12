<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Acme Industries',
            'document' => '12.345.678/0001-90',
            'email' => 'contact@acme.test',
            'phone' => '11999990000',
            'contact_name' => 'John Doe',
            'address_city' => 'Sao Paulo',
            'address_state' => 'SP',
        ], $overrides);
    }

    public function testAdminCreatesShowsUpdatesAndDeletesCustomerHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $created = $this->api('POST', 'customers', $token, $this->payload());

        $created->assertCreated()
            ->assertJsonPath('data.name', 'Acme Industries')
            ->assertJsonPath('data.document', '12345678000190')
            ->assertJsonPath('data.address.city', 'Sao Paulo')
            ->assertJsonPath('data.is_active', true);

        $id = $created->json('data.id');

        $this->api('GET', 'customers/' . $id, $token)->assertOk()->assertJsonPath('data.email', 'contact@acme.test');

        $this->api('PUT', 'customers/' . $id, $token, ['name' => 'Acme Renamed', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.name', 'Acme Renamed')
            ->assertJsonPath('data.is_active', false);

        $this->api('DELETE', 'customers/' . $id, $token)->assertOk();
        $this->api('GET', 'customers/' . $id, $token)->assertNotFound();
    }

    public function testListIsPaginatedAndSearchableHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->tenant->run(function (): void {
            Customer::factory()->create(['name' => 'Alpha Corp', 'document' => '11111111000111']);
            Customer::factory()->create(['name' => 'Beta Ltda', 'document' => '22222222000122', 'is_active' => false]);
            Customer::factory()->count(3)->create();
        });

        $this->api('GET', 'customers?per_page=2', $token)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.per_page', 2);

        $this->api('GET', 'customers?search=alpha', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Alpha Corp');

        $this->api('GET', 'customers?search=22.222.222', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Beta Ltda');

        $this->api('GET', 'customers?is_active=0', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function testSearchTreatsWildcardsLiterally(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->tenant->run(static function (): void {
            Customer::factory()->create(['name' => 'Alpha Corp']);
        });

        $this->api('GET', 'customers?search=%25', $token)->assertOk()->assertJsonCount(0, 'data');
    }

    public function testAgentCanReadButNotWriteSadPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $customerId = $this->tenant->run(static fn (): int => Customer::factory()->create()->id);

        $this->api('GET', 'customers', $token)->assertOk();
        $this->api('GET', 'customers/' . $customerId, $token)->assertOk();

        $this->api('POST', 'customers', $token, $this->payload())->assertForbidden();
        $this->api('PUT', 'customers/' . $customerId, $token, ['name' => 'X'])->assertForbidden();
        $this->api('DELETE', 'customers/' . $customerId, $token)->assertForbidden();
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesWithoutCustomerAccess(): array
    {
        return [
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('rolesWithoutCustomerAccess')]
    public function testTechnicianAndClientHaveNoAccessSadPath(UserRole $role): void
    {
        $token = $this->tokenFor($role);
        $customerId = $this->tenant->run(static fn (): int => Customer::factory()->create()->id);

        $this->api('GET', 'customers', $token)->assertForbidden();
        $this->api('GET', 'customers/' . $customerId, $token)->assertForbidden();
        $this->api('POST', 'customers', $token, $this->payload())->assertForbidden();
    }

    public function testUnauthenticatedRequestIsRejectedSadPath(): void
    {
        $this->api('GET', 'customers', null)->assertUnauthorized();
        $this->api('POST', 'customers', null, $this->payload())->assertUnauthorized();
    }

    public function testCreateValidatesPayloadSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'customers', $token, [
            'name' => '',
            'document' => '123',
            'email' => 'nope',
            'address_state' => 'SAO',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'document', 'email', 'address_state']);
    }

    public function testDuplicateDocumentIsRejectedRegardlessOfFormattingSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'customers', $token, $this->payload())->assertCreated();

        $this->api('POST', 'customers', $token, $this->payload(['name' => 'Other', 'document' => '12345678000190']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['document']);
    }

    public function testUpdateKeepingOwnDocumentIsAllowedButStealingAnotherIsNot(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $firstId = $this->api('POST', 'customers', $token, $this->payload())->json('data.id');
        $this->api('POST', 'customers', $token, $this->payload(['name' => 'Second', 'document' => '98765432000110']))->assertCreated();

        $this->api('PUT', 'customers/' . $firstId, $token, ['document' => '12345678000190', 'name' => 'Renamed'])->assertOk();

        $this->api('PUT', 'customers/' . $firstId, $token, ['document' => '98765432000110'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['document']);
    }

    public function testCustomersWithoutDocumentCanCoexistHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'customers', $token, ['name' => 'No Doc 1'])->assertCreated();
        $this->api('POST', 'customers', $token, ['name' => 'No Doc 2'])->assertCreated();
    }

    public function testListRejectsInvalidPerPageSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'customers?per_page=1000', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
    }

    public function testUnknownCustomerReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'customers/999999', $token)->assertNotFound();
        $this->api('PUT', 'customers/999999', $token, ['name' => 'X'])->assertNotFound();
        $this->api('DELETE', 'customers/999999', $token)->assertNotFound();
    }

    public function testCustomerWithLinkedTicketsCannotBeDeletedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customerId = $this->tenant->run(static fn (): int => Customer::factory()->create()->id);

        $this->tenant->run(static function () use ($customerId): void {
            Schema::create('tickets', static function ($table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
            });

            DB::table('tickets')->insert(['customer_id' => $customerId]);
        });

        $this->api('DELETE', 'customers/' . $customerId, $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer']);

        $this->tenant->run(static function () use ($customerId): void {
            DB::table('tickets')->delete();
        });

        $this->api('DELETE', 'customers/' . $customerId, $token)->assertOk();
    }

    public function testCustomersAreIsolatedBetweenTenantsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);

        $id = $this->api('POST', 'customers', $token, $this->payload())->json('data.id');

        $this->api('GET', 'customers', $otherToken, [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'customers/' . $id, $otherToken, [], $other)->assertNotFound();

        // The same document may exist in another tenant.
        $this->api('POST', 'customers', $otherToken, $this->payload(), $other)->assertCreated();

        // A token of another tenant is not valid here.
        $this->api('GET', 'customers', $otherToken)->assertUnauthorized();
    }

    public function testExpiredTenantCannotWriteButCanReadSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);

        $this->api('POST', 'customers', $token, $this->payload(), $expired)->assertForbidden();
        $this->api('GET', 'customers', $token, [], $expired)->assertOk();
    }
}
