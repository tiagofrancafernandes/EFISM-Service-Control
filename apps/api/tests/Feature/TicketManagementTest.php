<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketAssigned;
use App\Events\TicketOpened;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class TicketManagementTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    private function customer(?Tenant $tenant = null): Customer
    {
        return ($tenant ?? $this->tenant)->run(static fn (): Customer => Customer::factory()->create());
    }

    private function department(bool $isDefault = false, bool $isActive = true): Department
    {
        return $this->tenant->run(static fn (): Department => Department::factory()->create([
            'is_default' => $isDefault,
            'is_active' => $isActive,
        ]));
    }

    private function clientOf(Customer $customer): User
    {
        return $this->tenant->run(static function () use ($customer): User {
            $user = User::factory()->create([
                'email' => 'client-' . bin2hex(random_bytes(3)) . '@acme.test',
                'customer_id' => $customer->id,
            ]);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });
    }

    private function agentIn(Department ...$departments): User
    {
        $agent = $this->userFor(UserRole::AGENT);

        $this->tenant->run(static function () use ($agent, $departments): void {
            foreach ($departments as $department) {
                $agent->departments()->attach($department->id);
            }
        });

        return $agent;
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(Customer $customer, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Printer is down',
            'description' => 'The office printer does not turn on.',
            'customer_id' => $customer->id,
        ], $overrides);
    }

    public function testAdminOpensTicketWithProtocolAndCodeHappyPath(): void
    {
        Event::fake([TicketOpened::class]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $response = $this->api('POST', 'tickets', $token, $this->payload($customer, ['priority' => 'high']));

        $response->assertCreated()
            ->assertJsonPath('data.protocol', now()->utc()->format('Y') . '-000001')
            ->assertJsonPath('data.code', 'TKT-0001')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.assignee_id', null)
            ->assertJsonPath('data.allowed_transitions.0', 'in_progress');

        $this->assertSame(40, strlen((string) $response->json('data.public_token')));
        Event::assertDispatched(TicketOpened::class, 1);
    }

    public function testProtocolAndCodeIncrementAcrossTicketsAndTenantsAreIndependentHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);
        $otherCustomer = $this->customer($other);
        $year = now()->utc()->format('Y');

        $first = $this->api('POST', 'tickets', $token, $this->payload($customer));
        $second = $this->api('POST', 'tickets', $token, $this->payload($customer));
        $foreign = $this->api('POST', 'tickets', $otherToken, $this->payload($otherCustomer), $other);

        $this->assertSame($year . '-000001', $first->json('data.protocol'));
        $this->assertSame($year . '-000002', $second->json('data.protocol'));
        $this->assertSame('TKT-0002', $second->json('data.code'));
        $this->assertSame($year . '-000001', $foreign->json('data.protocol'));
        $this->assertSame('TKT-0001', $foreign->json('data.code'));
    }

    public function testFailedOpeningDoesNotConsumeAProtocolSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $this->api('POST', 'tickets', $token, ['title' => 'x'])->assertUnprocessable();
        $first = $this->api('POST', 'tickets', $token, $this->payload($customer));

        $this->assertSame(now()->utc()->format('Y') . '-000001', $first->json('data.protocol'));
    }

    public function testOpeningUsesTheDefaultDepartmentWhenNoneIsInformedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $default = $this->department(isDefault: true);

        $this->api('POST', 'tickets', $token, $this->payload($customer))
            ->assertCreated()
            ->assertJsonPath('data.department_id', $default->id);
    }

    public function testOpeningWithoutAnyDefaultDepartmentLeavesTicketUnroutedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tickets', $token, $this->payload($this->customer()))
            ->assertCreated()
            ->assertJsonPath('data.department_id', null);
    }

    public function testOpeningWithExplicitDepartmentCategoryTagsAndAssigneeHappyPath(): void
    {
        Event::fake([TicketAssigned::class]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $department = $this->department();
        $agent = $this->agentIn($department);
        $category = $this->tenant->run(static fn (): Category => Category::factory()->create());

        $response = $this->api('POST', 'tickets', $token, $this->payload($customer, [
            'department_id' => $department->id,
            'category_id' => $category->id,
            'assignee_id' => $agent->id,
            'tags' => ['#urgente', '#garantia'],
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.department_id', $department->id)
            ->assertJsonPath('data.category.id', $category->id)
            ->assertJsonPath('data.assignee_id', $agent->id)
            ->assertJsonCount(2, 'data.tags');
        Event::assertDispatched(TicketAssigned::class, 1);
    }

    public function testTagsAreReusedCaseInsensitivelyHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();

        $this->api('POST', 'tickets', $token, $this->payload($customer, ['tags' => ['#Urgente']]))->assertCreated();
        $this->api('POST', 'tickets', $token, $this->payload($customer, ['tags' => ['#urgente']]))->assertCreated();

        $this->assertSame(1, $this->tenant->run(static fn (): int => \Spatie\Tags\Tag::query()->count()));
    }

    public function testAgentOpensTicketForACustomerRequesterHappyPath(): void
    {
        $department = $this->department();
        $agent = $this->agentIn($department);
        $customer = $this->customer();
        $client = $this->clientOf($customer);

        $this->api('POST', 'tickets', $this->tokenOf($agent), $this->payload($customer, [
            'requester_id' => $client->id,
            'department_id' => $department->id,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.requester.id', $client->id);
    }

    public function testRequesterMustBelongToTheTicketCustomerSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $stranger = $this->clientOf($this->customer());

        $this->api('POST', 'tickets', $token, $this->payload($customer, ['requester_id' => $stranger->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['requester_id']);
    }

    public function testClientOpensTicketForTheirOwnCustomerHappyPath(): void
    {
        $customer = $this->customer();
        $client = $this->clientOf($customer);

        $this->api('POST', 'tickets', $this->tokenOf($client), [
            'title' => 'Cannot log in',
            'description' => 'Password reset fails.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.requester_id', $client->id)
            ->assertJsonPath('data.status', 'open');
    }

    public function testClientCannotOpenTicketForAnotherCustomerSadPath(): void
    {
        $client = $this->clientOf($this->customer());
        $otherCustomer = $this->customer();

        $this->api('POST', 'tickets', $this->tokenOf($client), $this->payload($otherCustomer))->assertForbidden();
        $this->assertSame(0, $this->tenant->run(static fn (): int => Ticket::query()->count()));
    }

    public function testClientCannotOpenTicketAsAnotherRequesterSadPath(): void
    {
        $customer = $this->customer();
        $client = $this->clientOf($customer);
        $colleague = $this->clientOf($customer);

        $this->api('POST', 'tickets', $this->tokenOf($client), $this->payload($customer, ['requester_id' => $colleague->id]))
            ->assertForbidden();
    }

    public function testClientCannotAssignOrTagTicketsSadPath(): void
    {
        $customer = $this->customer();
        $client = $this->clientOf($customer);
        $agent = $this->userFor(UserRole::AGENT);
        $token = $this->tokenOf($client);

        $this->api('POST', 'tickets', $token, $this->payload($customer, ['assignee_id' => $agent->id]))->assertForbidden();
        $this->api('POST', 'tickets', $token, $this->payload($customer, ['tags' => ['#x']]))->assertForbidden();
    }

    public function testClientWithoutCustomerCannotOpenTicketsSadPath(): void
    {
        $orphan = $this->userFor(UserRole::CLIENT);

        $this->api('POST', 'tickets', $this->tokenOf($orphan), [
            'title' => 'Help',
            'description' => 'Please',
        ])->assertForbidden();
    }

    public function testTechnicianCannotOpenOrListTicketsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::TECHNICIAN);

        $this->api('POST', 'tickets', $token, $this->payload($this->customer()))->assertForbidden();
        $this->api('GET', 'tickets', $token)->assertForbidden();
    }

    public function testAgentCannotOpenTicketInADepartmentTheyDoNotBelongToSadPath(): void
    {
        $own = $this->department();
        $foreign = $this->department();
        $agent = $this->agentIn($own);

        $this->api('POST', 'tickets', $this->tokenOf($agent), $this->payload($this->customer(), ['department_id' => $foreign->id]))
            ->assertForbidden();
    }

    public function testAgentAssignsAColleagueOfTheSameDepartmentWhenOpeningHappyPath(): void
    {
        $department = $this->department();
        $agent = $this->agentIn($department);
        $colleague = $this->agentIn($department);

        $this->api('POST', 'tickets', $this->tokenOf($agent), $this->payload($this->customer(), [
            'department_id' => $department->id,
            'assignee_id' => $colleague->id,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.assignee_id', $colleague->id);
    }

    public function testOpeningRejectsAssigneeOutsideTheDepartmentSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $department = $this->department();
        $outsider = $this->agentIn($this->department());

        $this->api('POST', 'tickets', $token, $this->payload($this->customer(), [
            'department_id' => $department->id,
            'assignee_id' => $outsider->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assignee_id']);

        $this->assertSame(0, $this->tenant->run(static fn (): int => Ticket::query()->count()));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidOpenPayloads(): array
    {
        return [
            'missing title' => [['title' => null], 'title'],
            'missing description' => [['description' => null], 'description'],
            'title too long' => [['title' => str_repeat('a', 256)], 'title'],
            'invalid priority' => [['priority' => 'urgent'], 'priority'],
            'unknown customer' => [['customer_id' => 999999], 'customer_id'],
            'unknown department' => [['department_id' => 999999], 'department_id'],
            'unknown category' => [['category_id' => 999999], 'category_id'],
            'unknown assignee' => [['assignee_id' => 999999], 'assignee_id'],
            'unknown requester' => [['requester_id' => 999999], 'requester_id'],
            'tags not array' => [['tags' => 'urgent'], 'tags'],
            'tag too long' => [['tags' => [str_repeat('a', 101)]], 'tags.0'],
        ];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidOpenPayloads')]
    public function testOpeningValidatesTheInputSadPath(array $override, string $errorKey): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tickets', $token, $this->payload($this->customer(), $override))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);
    }

    public function testOpeningRejectsInactiveCustomerDepartmentAndCategorySadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $inactiveCustomer = $this->tenant->run(static fn (): Customer => Customer::factory()->create(['is_active' => false]));
        $inactiveDepartment = $this->department(isActive: false);
        $inactiveCategory = $this->tenant->run(static fn (): Category => Category::factory()->create(['is_active' => false]));

        $this->api('POST', 'tickets', $token, $this->payload($inactiveCustomer))
            ->assertUnprocessable()->assertJsonValidationErrors(['customer_id']);
        $this->api('POST', 'tickets', $token, $this->payload($this->customer(), ['department_id' => $inactiveDepartment->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['department_id']);
        $this->api('POST', 'tickets', $token, $this->payload($this->customer(), ['category_id' => $inactiveCategory->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
    }

    public function testStaffMustInformTheCustomerSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'tickets', $token, ['title' => 'x', 'description' => 'y'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);
    }

    public function testUnauthenticatedRequestsAreRejectedSadPath(): void
    {
        $this->api('GET', 'tickets', null)->assertUnauthorized();
    }

    public function testUnauthenticatedWriteIsRejectedSadPath(): void
    {
        $this->api('POST', 'tickets', null, ['title' => 'x'])->assertUnauthorized();
    }

    public function testAdminShowsUpdatesAndDeletesTicketHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create());
        $category = $this->tenant->run(static fn (): Category => Category::factory()->create());

        $this->api('GET', 'tickets/' . $ticket->id, $token)
            ->assertOk()
            ->assertJsonPath('data.protocol', $ticket->protocol);

        $this->api('PUT', 'tickets/' . $ticket->id, $token, [
            'title' => 'Renamed',
            'priority' => 'critical',
            'category_id' => $category->id,
            'tags' => ['#recorrente'],
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.priority', 'critical')
            ->assertJsonPath('data.category.id', $category->id)
            ->assertJsonPath('data.tags.0', '#recorrente');

        $this->api('DELETE', 'tickets/' . $ticket->id, $token)->assertOk();
        $this->api('GET', 'tickets/' . $ticket->id, $token)->assertNotFound();
    }

    public function testUpdateCanReplaceAndClearTagsAndKeepsOtherFieldsHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['title' => 'Keep me']));

        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['tags' => ['#a', '#b']])
            ->assertOk()
            ->assertJsonCount(2, 'data.tags')
            ->assertJsonPath('data.title', 'Keep me');

        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['tags' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data.tags');
    }

    public function testUpdateValidationAndMissingTicketSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create());

        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['priority' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors(['priority']);
        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['department_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['department_id']);
        $this->api('PUT', 'tickets/999999', $token, ['title' => 'x'])->assertNotFound();
        $this->api('GET', 'tickets/999999', $token)->assertNotFound();
        $this->api('DELETE', 'tickets/999999', $token)->assertNotFound();
    }

    public function testClosedTicketCannotBeEditedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->status(TicketStatus::CLOSED)->create());

        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['title' => 'Late edit'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ticket']);
    }

    public function testChangingDepartmentUnassignsAnAssigneeWhoDoesNotBelongToTheNewOneHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $from = $this->department();
        $to = $this->department();
        $agent = $this->agentIn($from);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'department_id' => $from->id,
            'assignee_id' => $agent->id,
        ]));

        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['department_id' => $to->id])
            ->assertOk()
            ->assertJsonPath('data.department_id', $to->id)
            ->assertJsonPath('data.assignee_id', null);
    }

    public function testChangingDepartmentKeepsAnAssigneeWhoBelongsToTheNewOneHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $from = $this->department();
        $to = $this->department();
        $agent = $this->agentIn($from, $to);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'department_id' => $from->id,
            'assignee_id' => $agent->id,
        ]));

        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['department_id' => $to->id])
            ->assertOk()
            ->assertJsonPath('data.assignee_id', $agent->id);
    }

    public function testAgentCannotMoveTicketToADepartmentTheyDoNotBelongToSadPath(): void
    {
        $own = $this->department();
        $foreign = $this->department();
        $agent = $this->agentIn($own);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['department_id' => $own->id]));

        $this->api('PUT', 'tickets/' . $ticket->id, $this->tokenOf($agent), ['department_id' => $foreign->id])
            ->assertForbidden();
    }

    public function testOnlyAdminCanDeleteTicketsSadPath(): void
    {
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create());

        $this->api('DELETE', 'tickets/' . $ticket->id, $this->tokenFor(UserRole::AGENT))->assertForbidden();
        $this->api('DELETE', 'tickets/' . $ticket->id, $this->tokenFor(UserRole::CLIENT))->assertForbidden();
        $this->assertSame(1, $this->tenant->run(static fn (): int => Ticket::query()->count()));
    }

    public function testClientCannotUpdateTicketsSadPath(): void
    {
        $customer = $this->customer();
        $client = $this->clientOf($customer);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'customer_id' => $customer->id,
            'requester_id' => $client->id,
        ]));

        $this->api('PUT', 'tickets/' . $ticket->id, $this->tokenOf($client), ['title' => 'Mine'])->assertForbidden();
    }

    public function testClientSeesOnlyTheirOwnTicketsHappyAndSadPath(): void
    {
        $customer = $this->customer();
        $client = $this->clientOf($customer);
        $colleague = $this->clientOf($customer);
        $token = $this->tokenOf($client);

        $own = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'customer_id' => $customer->id,
            'requester_id' => $client->id,
        ]));
        $foreign = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'customer_id' => $customer->id,
            'requester_id' => $colleague->id,
        ]));
        $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['customer_id' => $customer->id]));

        $this->api('GET', 'tickets', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
        $this->api('GET', 'tickets/' . $own->id, $token)->assertOk();
        $this->api('GET', 'tickets/' . $foreign->id, $token)->assertForbidden();
    }

    public function testAgentSeesOnlyTicketsOfOwnDepartmentsAndUnroutedOnesHappyAndSadPath(): void
    {
        $own = $this->department();
        $foreign = $this->department();
        $agent = $this->agentIn($own);
        $token = $this->tokenOf($agent);

        $mine = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['department_id' => $own->id]));
        $unrouted = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['department_id' => null]));
        $hidden = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create(['department_id' => $foreign->id]));

        $ids = collect($this->api('GET', 'tickets', $token)->assertOk()->json('data'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$mine->id, $unrouted->id], $ids);
        $this->api('GET', 'tickets/' . $hidden->id, $token)->assertForbidden();
        $this->api('PUT', 'tickets/' . $hidden->id, $token, ['title' => 'x'])->assertForbidden();
    }

    public function testAdminSeesTicketsOfEveryDepartmentHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->tenant->run(function (): void {
            Ticket::factory()->create(['department_id' => Department::factory()->create()->id]);
            Ticket::factory()->create(['department_id' => Department::factory()->create()->id]);
            Ticket::factory()->create(['department_id' => null]);
        });

        $this->api('GET', 'tickets', $token)->assertOk()->assertJsonCount(3, 'data');
    }

    public function testListFiltersByStatusPriorityQueueAssigneeAndMoreHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $department = $this->department();
        $agent = $this->agentIn($department);
        $customer = $this->customer();
        $category = $this->tenant->run(static fn (): Category => Category::factory()->create());

        $target = $this->tenant->run(static fn (): Ticket => Ticket::factory()
            ->status(TicketStatus::IN_PROGRESS)
            ->priority(TicketPriority::CRITICAL)
            ->create([
                'title' => 'Server on fire',
                'department_id' => $department->id,
                'assignee_id' => $agent->id,
                'customer_id' => $customer->id,
                'category_id' => $category->id,
            ]));
        $this->tenant->run(static function () use ($target): void {
            $target->attachTag('#urgente');
            Ticket::factory()->count(3)->create();
            Ticket::factory()->status(TicketStatus::RESOLVED)->create();
        });

        $this->assertListIds($token, 'status=in_progress', [$target->id]);
        $this->assertListIds($token, 'status[]=in_progress&status[]=resolved', null, 2);
        $this->assertListIds($token, 'status=in_progress,resolved', null, 2);
        $this->assertListIds($token, 'priority=critical', [$target->id]);
        $this->assertListIds($token, 'priority=critical,high', [$target->id]);
        $this->assertListIds($token, 'department_id=' . $department->id, [$target->id]);
        $this->assertListIds($token, 'department_id[]=' . $department->id, [$target->id]);
        $this->assertListIds($token, 'assignee_id=' . $agent->id, [$target->id]);
        $this->assertListIds($token, 'customer_id=' . $customer->id, [$target->id]);
        $this->assertListIds($token, 'category_id=' . $category->id, [$target->id]);
        $this->assertListIds($token, 'tag=' . urlencode('#urgente'), [$target->id]);
        $this->assertListIds($token, 'tag=' . urlencode('#URGENTE'), [$target->id]);
        $this->assertListIds($token, 'search=fire', [$target->id]);
        $this->assertListIds($token, 'search=' . $target->protocol, [$target->id]);
        $this->assertListIds($token, 'search=' . strtolower($target->code), [$target->id]);
        $this->assertListIds($token, 'unassigned=1', null, 4);
        $this->assertListIds($token, 'tag=' . urlencode('#missing'), []);
        $this->assertListIds($token, 'search=%25', []);
    }

    public function testListFilterByMineRequesterAndDateRangeHappyPath(): void
    {
        $admin = $this->userFor(UserRole::ADMIN);
        $token = $this->tokenOf($admin);
        $customer = $this->customer();
        $client = $this->clientOf($customer);

        $mine = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'assignee_id' => $admin->id,
            'requester_id' => $client->id,
            'customer_id' => $customer->id,
        ]));
        $old = $this->tenant->run(static function (): Ticket {
            $ticket = Ticket::factory()->create();
            $ticket->forceFill(['created_at' => now()->utc()->subDays(30)])->save();

            return $ticket;
        });

        $this->assertListIds($token, 'mine=1', [$mine->id]);
        $this->assertListIds($token, 'requester_id=' . $client->id, [$mine->id]);
        $this->assertListIds($token, 'created_from=' . urlencode(now()->utc()->subDays(1)->toIso8601String()), [$mine->id]);
        $this->assertListIds($token, 'created_to=' . urlencode(now()->utc()->subDays(10)->toIso8601String()), [$old->id]);
    }

    public function testListIsPaginatedAndSortableHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->tenant->run(static function (): void {
            Ticket::factory()->priority(TicketPriority::LOW)->create(['title' => 'A']);
            Ticket::factory()->priority(TicketPriority::HIGH)->create(['title' => 'B']);
            Ticket::factory()->priority(TicketPriority::MEDIUM)->create(['title' => 'C']);
        });

        $page = $this->api('GET', 'tickets?per_page=2', $token)->assertOk();
        $page->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2);
        $this->assertSame('C', $page->json('data.0.title'));

        $oldestFirst = $this->api('GET', 'tickets?sort=created_at', $token)->json('data');
        $this->assertSame('A', $oldestFirst[0]['title']);

        $unknownSortFallsBack = $this->api('GET', 'tickets?sort=-title', $token)->assertOk()->json('data');
        $this->assertSame('C', $unknownSortFallsBack[0]['title']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'invalid status' => ['status=wrong'],
            'invalid status in csv' => ['status=open,wrong'],
            'invalid status in array' => ['status[]=wrong'],
            'invalid priority' => ['priority=urgent'],
            'invalid priority in csv' => ['priority=low,wrong'],
            'non numeric department csv' => ['department_id=1,abc'],
            'non numeric assignee' => ['assignee_id=abc'],
            'invalid date' => ['created_from=yesterday-ish'],
            'per_page too large' => ['per_page=1000'],
            'per_page zero' => ['per_page=0'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function testListRejectsInvalidFiltersSadPath(string $query): void
    {
        $this->api('GET', 'tickets?' . $query, $this->tokenFor(UserRole::ADMIN))->assertUnprocessable();
    }

    public function testTicketsAreIsolatedBetweenTenantsSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create());

        $this->api('GET', 'tickets', $otherToken, [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'tickets/' . $ticket->id, $otherToken, [], $other)->assertNotFound();
        $this->api('PUT', 'tickets/' . $ticket->id, $otherToken, ['title' => 'Hijack'], $other)->assertNotFound();
        $this->api('DELETE', 'tickets/' . $ticket->id, $otherToken, [], $other)->assertNotFound();
        $this->api('GET', 'tickets/' . $ticket->id, $token)->assertOk();
    }

    public function testTokenOfAnotherTenantCannotReadTicketsSadPath(): void
    {
        $other = $this->createTenant();
        $foreignToken = $this->tokenFor(UserRole::ADMIN, $other);

        $this->api('GET', 'tickets', $foreignToken)->assertUnauthorized();
    }

    public function testCustomerCategoryAndDepartmentWithTicketsCannotBeDeletedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $customer = $this->customer();
        $department = $this->department();
        $category = $this->tenant->run(static fn (): Category => Category::factory()->create());
        $this->tenant->run(static fn (): Ticket => Ticket::factory()->create([
            'customer_id' => $customer->id,
            'department_id' => $department->id,
            'category_id' => $category->id,
        ]));

        $this->api('DELETE', 'customers/' . $customer->id, $token)->assertUnprocessable();
        $this->api('DELETE', 'departments/' . $department->id, $token)->assertUnprocessable();
        $this->api('DELETE', 'categories/' . $category->id, $token)->assertUnprocessable();
    }

    public function testExpiredTenantCannotWriteButCanReadSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::SUSPENDED,
            'paid_until' => now()->utc()->subDays(60),
            'trial_ends_at' => now()->utc()->subDays(90),
        ]);
        $token = $this->tokenFor(UserRole::ADMIN, $expired);
        $customer = $this->customer($expired);
        $ticket = $expired->run(static fn (): Ticket => Ticket::factory()->create());

        $this->api('POST', 'tickets', $token, $this->payload($customer), $expired)->assertForbidden();
        $this->api('PUT', 'tickets/' . $ticket->id, $token, ['title' => 'x'], $expired)->assertForbidden();
        $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => 'closed'], $expired)->assertForbidden();
        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $token, ['assignee_id' => null], $expired)->assertForbidden();
        $this->api('DELETE', 'tickets/' . $ticket->id, $token, [], $expired)->assertForbidden();
        $this->api('GET', 'tickets', $token, [], $expired)->assertOk();
        $this->api('GET', 'tickets/' . $ticket->id, $token, [], $expired)->assertOk();
    }

    /**
     * @param list<int>|null $expectedIds
     */
    private function assertListIds(string $token, string $query, ?array $expectedIds, ?int $expectedCount = null): void
    {
        $response = $this->api('GET', 'tickets?' . $query, $token)->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        if ($expectedIds !== null) {
            $this->assertEqualsCanonicalizing($expectedIds, $ids, 'Unexpected result for ?' . $query);

            return;
        }

        $this->assertCount((int) $expectedCount, $ids, 'Unexpected count for ?' . $query);
    }
}
