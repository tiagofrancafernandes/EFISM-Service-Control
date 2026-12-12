<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketAssigned;
use App\Events\TicketStatusChanged;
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

class TicketWorkflowTest extends TestCase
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
     * @param array<string, mixed> $attributes
     */
    private function ticket(array $attributes = []): Ticket
    {
        return $this->tenant->run(static fn (): Ticket => Ticket::factory()->create($attributes));
    }

    private function department(): Department
    {
        return $this->tenant->run(static fn (): Department => Department::factory()->create());
    }

    private function member(Department $department, UserRole $role = UserRole::AGENT): User
    {
        $user = $this->userFor($role);

        $this->tenant->run(static function () use ($user, $department): void {
            $user->departments()->attach($department->id);
        });

        return $user;
    }

    public function testAdminMovesTicketThroughItsLifecycleHappyPath(): void
    {
        Event::fake([TicketStatusChanged::class]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => 'waiting_client'])
            ->assertOk()->assertJsonPath('data.status', 'waiting_client');
        $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => 'in_progress'])->assertOk();

        $resolved = $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => 'resolved'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertNotNull($resolved->json('data.resolved_at'));

        $closed = $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => 'closed'])
            ->assertOk()->assertJsonPath('data.allowed_transitions', []);
        $this->assertNotNull($closed->json('data.closed_at'));

        Event::assertDispatchedTimes(TicketStatusChanged::class, 5);
    }

    public function testInvalidTransitionReturnsUnprocessableSadPath(): void
    {
        Event::fake([TicketStatusChanged::class]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/status', $token, ['status' => 'open'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $closed = $this->ticket(['status' => TicketStatus::CLOSED]);

        $this->api('POST', 'tickets/' . $closed->id . '/status', $token, ['status' => 'in_progress'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $resolved = $this->ticket(['status' => TicketStatus::RESOLVED]);

        $this->api('POST', 'tickets/' . $resolved->id . '/status', $token, ['status' => 'waiting_part'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);

        Event::assertNotDispatched(TicketStatusChanged::class);
        $this->assertSame(
            TicketStatus::OPEN,
            $this->tenant->run(static fn (): TicketStatus => Ticket::query()->findOrFail($ticket->id)->status),
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidStatusValues(): array
    {
        return [
            'missing' => [null],
            'unknown' => ['archived'],
            'wrong case' => ['OPEN'],
            'array' => [['open']],
        ];
    }

    #[DataProvider('invalidStatusValues')]
    public function testStatusMustBeAValidValueSadPath(mixed $status): void
    {
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/status', $this->tokenFor(UserRole::ADMIN), ['status' => $status])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);
    }

    public function testAgentChangesStatusOnlyInOwnDepartmentsHappyAndSadPath(): void
    {
        $own = $this->department();
        $foreign = $this->department();
        $agent = $this->member($own);
        $token = $this->tokenOf($agent);
        $mine = $this->ticket(['department_id' => $own->id]);
        $theirs = $this->ticket(['department_id' => $foreign->id]);

        $this->api('POST', 'tickets/' . $mine->id . '/status', $token, ['status' => 'in_progress'])->assertOk();
        $this->api('POST', 'tickets/' . $theirs->id . '/status', $token, ['status' => 'in_progress'])->assertForbidden();
    }

    public function testClientAndTechnicianCannotChangeStatusSadPath(): void
    {
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/status', $this->tokenFor(UserRole::CLIENT), ['status' => 'closed'])->assertForbidden();
        $this->api('POST', 'tickets/' . $ticket->id . '/status', $this->tokenFor(UserRole::TECHNICIAN), ['status' => 'closed'])->assertForbidden();
    }

    public function testStatusChangeRequiresAuthenticationAndAnExistingTicketSadPath(): void
    {
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/status', null, ['status' => 'closed'])->assertUnauthorized();
    }

    public function testStatusChangeOfUnknownTicketIsNotFoundSadPath(): void
    {
        $this->api('POST', 'tickets/999999/status', $this->tokenFor(UserRole::ADMIN), ['status' => 'closed'])->assertNotFound();
    }

    public function testStatusChangeIsIsolatedBetweenTenantsSadPath(): void
    {
        $other = $this->createTenant();
        $otherToken = $this->tokenFor(UserRole::ADMIN, $other);
        $ticket = $this->ticket();

        $this->api('POST', 'tickets/' . $ticket->id . '/status', $otherToken, ['status' => 'closed'], $other)->assertNotFound();
    }

    public function testAdminAssignsReassignsAndUnassignsHappyPath(): void
    {
        Event::fake([TicketAssigned::class]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $department = $this->department();
        $first = $this->member($department);
        $second = $this->member($department);
        $ticket = $this->ticket(['department_id' => $department->id]);
        $url = 'tickets/' . $ticket->id . '/assignee';

        $this->api('PUT', $url, $token, ['assignee_id' => $first->id])
            ->assertOk()->assertJsonPath('data.assignee.id', $first->id);
        $this->api('PUT', $url, $token, ['assignee_id' => $second->id])
            ->assertOk()->assertJsonPath('data.assignee_id', $second->id);
        $this->api('PUT', $url, $token, ['assignee_id' => null])
            ->assertOk()->assertJsonPath('data.assignee_id', null);

        Event::assertDispatchedTimes(TicketAssigned::class, 3);
        Event::assertDispatched(
            TicketAssigned::class,
            static fn (TicketAssigned $event): bool => $event->previousAssigneeId === $first->id,
        );
    }

    public function testAssigningTheSameAssigneeIsANoOpHappyPath(): void
    {
        Event::fake([TicketAssigned::class]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket(['assignee_id' => $agent->id]);

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $token, ['assignee_id' => $agent->id])
            ->assertOk()->assertJsonPath('data.assignee_id', $agent->id);

        Event::assertNotDispatched(TicketAssigned::class);
    }

    public function testAdminCanAssignAnyAgentToATicketWithoutDepartmentHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket(['department_id' => null]);

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $this->tokenFor(UserRole::ADMIN), ['assignee_id' => $agent->id])
            ->assertOk()->assertJsonPath('data.assignee_id', $agent->id);
    }

    public function testAdminMayBeAssignedToAnyDepartmentHappyPath(): void
    {
        $admin = $this->userFor(UserRole::ADMIN);
        $ticket = $this->ticket(['department_id' => $this->department()->id]);

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $this->tokenOf($admin), ['assignee_id' => $admin->id])
            ->assertOk()->assertJsonPath('data.assignee_id', $admin->id);
    }

    public function testAssigneeOutsideTheTicketDepartmentIsRejectedSadPath(): void
    {
        $department = $this->department();
        $outsider = $this->member($this->department());
        $ticket = $this->ticket(['department_id' => $department->id]);

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $this->tokenFor(UserRole::ADMIN), ['assignee_id' => $outsider->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['assignee_id']);
    }

    public function testAssigneeWithoutStaffPermissionsIsRejectedSadPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);

        foreach ([UserRole::CLIENT, UserRole::TECHNICIAN] as $role) {
            $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $token, ['assignee_id' => $this->userFor($role)->id])
                ->assertUnprocessable()->assertJsonValidationErrors(['assignee_id']);
        }
    }

    public function testClosedTicketCannotBeReassignedSadPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket(['status' => TicketStatus::CLOSED]);

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', $this->tokenFor(UserRole::ADMIN), ['assignee_id' => $agent->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['ticket']);
    }

    public function testAssignmentValidationSadPath(): void
    {
        $ticket = $this->ticket();
        $token = $this->tokenFor(UserRole::ADMIN);
        $url = 'tickets/' . $ticket->id . '/assignee';

        $this->api('PUT', $url, $token, [])->assertUnprocessable()->assertJsonValidationErrors(['assignee_id']);
        $this->api('PUT', $url, $token, ['assignee_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors(['assignee_id']);
        $this->api('PUT', $url, $token, ['assignee_id' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors(['assignee_id']);
        $this->api('PUT', 'tickets/999999/assignee', $token, ['assignee_id' => null])->assertNotFound();
    }

    public function testAssignmentIsForbiddenForClientsTechniciansAndOtherDepartmentsSadPath(): void
    {
        $own = $this->department();
        $foreign = $this->department();
        $agent = $this->member($own);
        $ticket = $this->ticket(['department_id' => $foreign->id]);
        $url = 'tickets/' . $ticket->id . '/assignee';

        $this->api('PUT', $url, $this->tokenOf($agent), ['assignee_id' => null])->assertForbidden();
        $this->api('PUT', $url, $this->tokenFor(UserRole::CLIENT), ['assignee_id' => null])->assertForbidden();
        $this->api('PUT', $url, $this->tokenFor(UserRole::TECHNICIAN), ['assignee_id' => null])->assertForbidden();
    }

    public function testAssignmentRequiresAuthenticationSadPath(): void
    {
        $ticket = $this->ticket();

        $this->api('PUT', 'tickets/' . $ticket->id . '/assignee', null, ['assignee_id' => null])->assertUnauthorized();
    }

    public function testCustomerFactoryTicketsKeepCustomerLinkHappyPath(): void
    {
        $customer = $this->tenant->run(static fn (): Customer => Customer::factory()->create());
        $ticket = $this->ticket(['customer_id' => $customer->id]);

        $this->assertSame($customer->id, $ticket->customer_id);
    }
}
