<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ServiceOrderStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Department;
use App\Models\ServiceOrder;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Services\Domain\ServiceOrderConversionService;
use App\Services\Domain\TicketTimelineService;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class ServiceOrderTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        config(['attachments.disk' => 'attachments-test']);
        Storage::fake('attachments-test');

        $this->tenant = $this->createTenant();
    }

    /**
     * Attributes that satisfy the completion rules (technical report and client signature).
     *
     * @return array<string, mixed>
     */
    private function completionReady(): array
    {
        return [
            'technical_report' => 'Replaced the fuser unit.',
            'client_signature_path' => 'tenants/test/signature.png',
            'client_signer_name' => 'Jane Client',
            'client_signed_at' => now()->utc(),
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function ticket(array $attributes = [], ?Tenant $tenant = null): Ticket
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): Ticket => Ticket::factory()->create($attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function order(Ticket $ticket, array $attributes = [], ?Tenant $tenant = null): ServiceOrder
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): ServiceOrder => ServiceOrder::factory()->create(array_merge([
            'ticket_id' => $ticket->id,
            'protocol' => $ticket->protocol,
            'title' => $ticket->title,
            'customer_id' => $ticket->customer_id,
            'department_id' => $ticket->department_id,
            'requester_id' => $ticket->requester_id,
        ], $attributes)));
    }

    private function department(): Department
    {
        return $this->tenant->run(static fn (): Department => Department::factory()->create());
    }

    private function agentIn(Department $department): User
    {
        $agent = $this->userFor(UserRole::AGENT);
        $this->tenant->run(static fn () => $agent->departments()->attach($department->id));

        return $agent;
    }

    private function client(?Customer $customer = null): User
    {
        $client = $this->userFor(UserRole::CLIENT);

        if ($customer !== null) {
            $this->tenant->run(static function () use ($client, $customer): void {
                $client->forceFill(['customer_id' => $customer->id])->save();
            });
        }

        return $client;
    }

    private function convert(Ticket $ticket, ?string $token, array $payload = [], ?Tenant $tenant = null): \Illuminate\Testing\TestResponse
    {
        return $this->api('POST', 'tickets/' . $ticket->id . '/service-orders', $token, $payload, $tenant);
    }

    private function future(int $days = 2): string
    {
        return now()->utc()->addDays($days)->toIso8601String();
    }

    private function ticketStatus(Ticket $ticket, ?Tenant $tenant = null): TicketStatus
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): TicketStatus => Ticket::query()->findOrFail($ticket->id)->status);
    }

    private function orderCount(?Tenant $tenant = null): int
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): int => ServiceOrder::query()->count());
    }

    /**
     * @return list<string>
     */
    private function timelineTypes(Ticket $ticket): array
    {
        return $this->tenant->run(static fn (): array => TicketTimeline::query()
            ->where('ticket_id', $ticket->id)
            ->orderBy('id')
            ->pluck('type')
            ->map(static fn (mixed $type): string => $type instanceof \BackedEnum ? (string) $type->value : (string) $type)
            ->all());
    }

    // ---------------------------------------------------------------- conversion happy path

    public function testAgentConvertsATicketInheritingEverythingHappyPath(): void
    {
        $customer = $this->tenant->run(static fn (): Customer => Customer::factory()->create([
            'address_street' => 'Rua das Flores',
            'address_number' => '120',
            'address_complement' => 'Sala 3',
            'address_district' => 'Centro',
            'address_city' => 'Curitiba',
            'address_state' => 'PR',
            'address_zipcode' => '80000-000',
        ]));
        $department = $this->department();
        $requester = $this->client($customer);
        $agent = $this->agentIn($department);
        $ticket = $this->ticket([
            'customer_id' => $customer->id,
            'department_id' => $department->id,
            'requester_id' => $requester->id,
            'title' => 'Printer offline',
            'description' => 'The printer on floor 2 is offline.',
        ]);
        $token = $this->tokenOf($agent);

        $this->tenant->run(static function () use ($ticket, $agent): void {
            TicketTimelineService::reply($ticket, $agent, 'We are checking it.');
            TicketTimelineService::addInternalNote($ticket, $agent, 'Probably the fuser unit.');
        });

        $response = $this->convert($ticket, $token)
            ->assertCreated()
            ->assertJsonPath('data.code', 'OS-0001')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.protocol', $ticket->protocol)
            ->assertJsonPath('data.ticket_id', $ticket->id)
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.department_id', $department->id)
            ->assertJsonPath('data.requester_id', $requester->id)
            ->assertJsonPath('data.title', 'Printer offline')
            ->assertJsonPath('data.description', 'The printer on floor 2 is offline.')
            ->assertJsonPath('data.address', 'Rua das Flores, 120 - Sala 3 - Centro - Curitiba/PR - 80000-000')
            ->assertJsonPath('data.technician_id', null)
            ->assertJsonPath('data.created_by.id', $agent->id)
            ->assertJsonPath('data.ticket.code', $ticket->code);

        $history = $response->json('data.ticket_history');
        $this->assertSame(['public_reply', 'internal_note'], array_column($history, 'type'));
        $this->assertSame('We are checking it.', $history[0]['content']);
        $this->assertSame('Probably the fuser unit.', $history[1]['content']);
        $this->assertTrue($history[1]['is_internal']);
    }

    public function testConversionWritesTheOsConvertedTimelineEntryHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket();
        $token = $this->tokenOf($agent);

        $orderId = $this->convert($ticket, $token)->assertCreated()->json('data.id');

        $this->api('GET', 'tickets/' . $ticket->id . '/timeline', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'os_converted')
            ->assertJsonPath('data.0.is_internal', true)
            ->assertJsonPath('data.0.author.id', $agent->id)
            ->assertJsonPath('data.0.metadata.service_order_id', $orderId)
            ->assertJsonPath('data.0.metadata.code', 'OS-0001');
    }

    public function testAdminConvertsWithTechnicianAndScheduleHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket();
        $when = $this->future();

        $this->convert($ticket, $this->tokenFor(UserRole::ADMIN), [
            'technician_id' => $technician->id,
            'scheduled_for' => $when,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.technician_id', $technician->id)
            ->assertJsonPath('data.technician.name', $technician->name)
            ->assertJsonPath('data.scheduled_for', \Carbon\Carbon::parse($when)->utc()->toIso8601String());
    }

    public function testConversionWithTechnicianOnlyStaysPendingHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);

        $this->convert($this->ticket(), $this->tokenFor(UserRole::AGENT), ['technician_id' => $technician->id])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.technician_id', $technician->id);
    }

    public function testConversionDoesNotChangeTheTicketStatusHappyPath(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::WAITING_CLIENT]);

        $this->convert($ticket, $this->tokenFor(UserRole::AGENT))->assertCreated();

        $this->assertSame(TicketStatus::WAITING_CLIENT, $this->ticketStatus($ticket));
    }

    public function testConversionOfACustomerWithoutAddressLeavesItEmptyHappyPath(): void
    {
        $customer = $this->tenant->run(static fn (): Customer => Customer::factory()->create([
            'address_street' => null,
            'address_number' => null,
            'address_complement' => null,
            'address_district' => null,
            'address_city' => null,
            'address_state' => null,
            'address_zipcode' => null,
        ]));

        $this->convert($this->ticket(['customer_id' => $customer->id]), $this->tokenFor(UserRole::AGENT))
            ->assertCreated()
            ->assertJsonPath('data.address', null);
    }

    public function testHistoryIsASnapshotTakenAtConversionHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket();

        $id = $this->convert($ticket, $this->tokenOf($agent))->assertCreated()->json('data.id');

        $this->tenant->run(static fn () => TicketTimelineService::reply($ticket, $agent, 'Later reply.'));

        $this->api('GET', 'service-orders/' . $id, $this->tokenOf($agent))
            ->assertOk()
            ->assertJsonCount(0, 'data.ticket_history');
    }

    // ---------------------------------------------------------------- conversion sad paths

    public function testConversionOfAMissingTicketReturns404SadPath(): void
    {
        $this->api('POST', 'tickets/99999/service-orders', $this->tokenFor(UserRole::AGENT))->assertNotFound();
    }

    public function testResolvedAndClosedTicketsCannotBeConvertedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        foreach ([TicketStatus::RESOLVED, TicketStatus::CLOSED] as $status) {
            $this->convert($this->ticket(['status' => $status]), $token)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['ticket']);
        }

        $this->assertSame(0, $this->orderCount());
    }

    public function testConversionWithoutAuthenticationReturns401SadPath(): void
    {
        $this->convert($this->ticket(), null)->assertUnauthorized();
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesThatCannotConvert(): array
    {
        return [
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('rolesThatCannotConvert')]
    public function testRolesWithoutPermissionCannotConvertSadPath(UserRole $role): void
    {
        $this->convert($this->ticket(), $this->tokenFor($role))->assertForbidden();

        $this->assertSame(0, $this->orderCount());
    }

    public function testAgentCannotConvertATicketOfAnotherDepartmentSadPath(): void
    {
        $agent = $this->agentIn($this->department());
        $ticket = $this->ticket(['department_id' => $this->department()->id]);

        $this->convert($ticket, $this->tokenOf($agent))->assertForbidden();

        $this->assertSame(0, $this->orderCount());
    }

    public function testAgentConvertsTicketsOfItsDepartmentAndUnroutedOnesHappyPath(): void
    {
        $department = $this->department();
        $token = $this->tokenOf($this->agentIn($department));

        $this->convert($this->ticket(['department_id' => $department->id]), $token)->assertCreated();
        $this->convert($this->ticket(), $token)->assertCreated();
    }

    // ---------------------------------------------------------------- duplicate active order

    public function testSecondActiveOrderForTheSameTicketIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $ticket = $this->ticket();

        $this->convert($ticket, $token)->assertCreated();

        $this->convert($ticket, $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['justification']);

        $this->assertSame(1, $this->orderCount());
        $this->assertSame(['os_converted'], $this->timelineTypes($ticket));
    }

    public function testBlankJustificationDoesNotUnlockASecondOrderSadPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $ticket = $this->ticket();

        $this->convert($ticket, $token)->assertCreated();

        $this->convert($ticket, $token, ['justification' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['justification']);
    }

    public function testJustifiedSecondActiveOrderIsAcceptedAndRecordedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $ticket = $this->ticket();

        $this->convert($ticket, $token)->assertCreated()->assertJsonPath('data.code', 'OS-0001');

        $this->convert($ticket, $token, ['justification' => 'Follow-up visit for the second device.'])
            ->assertCreated()
            ->assertJsonPath('data.code', 'OS-0002')
            ->assertJsonPath('data.conversion_justification', 'Follow-up visit for the second device.');

        $this->assertSame(2, $this->orderCount());

        $entry = $this->tenant->run(static fn (): TicketTimeline => TicketTimeline::query()
            ->where('ticket_id', $ticket->id)->orderByDesc('id')->firstOrFail());

        $this->assertSame('Follow-up visit for the second device.', $entry->metadata['justification']);
    }

    /**
     * @return array<string, array{ServiceOrderStatus}>
     */
    public static function activeStatuses(): array
    {
        return [
            'pending' => [ServiceOrderStatus::PENDING],
            'scheduled' => [ServiceOrderStatus::SCHEDULED],
            'in_progress' => [ServiceOrderStatus::IN_PROGRESS],
        ];
    }

    #[DataProvider('activeStatuses')]
    public function testEveryActiveStatusBlocksAnUnjustifiedOrderSadPath(ServiceOrderStatus $status): void
    {
        $ticket = $this->ticket();
        $this->order($ticket, ['status' => $status]);

        $this->convert($ticket, $this->tokenFor(UserRole::AGENT))->assertUnprocessable();
    }

    /**
     * @return array<string, array{ServiceOrderStatus}>
     */
    public static function finalStatuses(): array
    {
        return [
            'completed' => [ServiceOrderStatus::COMPLETED],
            'cancelled' => [ServiceOrderStatus::CANCELLED],
        ];
    }

    #[DataProvider('finalStatuses')]
    public function testFinishedOrdersDoNotBlockANewConversionHappyPath(ServiceOrderStatus $status): void
    {
        $ticket = $this->ticket();
        $this->order($ticket, ['status' => $status]);

        $this->convert($ticket, $this->tokenFor(UserRole::AGENT))->assertCreated();
    }

    public function testTwoDifferentTicketsEachGetTheirOwnOrderHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);

        $this->convert($this->ticket(), $token)->assertCreated();
        $this->convert($this->ticket(), $token)->assertCreated();

        $this->assertSame(2, $this->orderCount());
    }

    // ---------------------------------------------------------------- technician validation

    public function testNonExistentTechnicianIsRejectedSadPath(): void
    {
        $ticket = $this->ticket();

        $this->convert($ticket, $this->tokenFor(UserRole::AGENT), ['technician_id' => 99999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technician_id']);

        $this->assertSame(0, $this->orderCount());
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonTechnicianRoles(): array
    {
        return [
            'admin' => [UserRole::ADMIN],
            'agent' => [UserRole::AGENT],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('nonTechnicianRoles')]
    public function testUserWithoutTheTechnicianRoleCannotBeAssignedSadPath(UserRole $role): void
    {
        $user = $this->userFor($role);
        $ticket = $this->ticket();

        $this->convert($ticket, $this->tokenFor(UserRole::ADMIN), ['technician_id' => $user->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technician_id']);

        $this->assertSame(0, $this->orderCount());
        $this->assertSame([], $this->timelineTypes($ticket));
    }

    public function testTechnicianOfAnotherTenantIsRejectedSadPath(): void
    {
        $other = $this->createTenant();
        $foreign = $this->userFor(UserRole::TECHNICIAN, $other);
        // Make sure the id is not accidentally valid inside the first tenant.
        $this->assertSame(0, $this->tenant->run(static fn (): int => User::query()->whereKey($foreign->id)->count()));

        $this->convert($this->ticket(), $this->tokenFor(UserRole::ADMIN), ['technician_id' => $foreign->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technician_id']);
    }

    public function testTechnicianWithSameIdAsAnotherTenantsTechnicianIsScopedToItsTenantHappyPath(): void
    {
        $other = $this->createTenant();
        $foreignTechnician = $this->userFor(UserRole::TECHNICIAN, $other);
        $ownAdmin = $this->userFor(UserRole::ADMIN);

        // In the first tenant the same numeric id belongs to an admin, never to the foreign technician.
        $this->assertSame($foreignTechnician->id, $ownAdmin->id);

        $this->convert($this->ticket(), $this->tokenOf($ownAdmin), ['technician_id' => $foreignTechnician->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technician_id']);
    }

    public function testScheduleWithoutTechnicianIsRejectedSadPath(): void
    {
        $this->convert($this->ticket(), $this->tokenFor(UserRole::AGENT), ['scheduled_for' => $this->future()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['technician_id']);
    }

    public function testPastAndInvalidScheduleDatesAreRejectedSadPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $token = $this->tokenFor(UserRole::AGENT);

        $this->convert($this->ticket(), $token, [
            'technician_id' => $technician->id,
            'scheduled_for' => now()->utc()->subDay()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['scheduled_for']);

        $this->convert($this->ticket(), $token, [
            'technician_id' => $technician->id,
            'scheduled_for' => 'not-a-date',
        ])->assertUnprocessable()->assertJsonValidationErrors(['scheduled_for']);

        $this->assertSame(0, $this->orderCount());
    }

    public function testInvalidConversionPayloadTypesAreRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);

        $this->convert($this->ticket(), $token, ['technician_id' => 'abc'])
            ->assertUnprocessable()->assertJsonValidationErrors(['technician_id']);
        $this->convert($this->ticket(), $token, ['justification' => str_repeat('a', 2001)])
            ->assertUnprocessable()->assertJsonValidationErrors(['justification']);
    }

    // ---------------------------------------------------------------- atomicity

    public function testFailureMidConversionLeavesNoOrphanOrderNorPartialTimelineSadPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket();

        $this->tenant->run(function () use ($ticket, $agent): void {
            TicketTimeline::creating(static function (): void {
                throw new RuntimeException('Forced failure while writing the timeline.');
            });

            try {
                ServiceOrderConversionService::fromTicket($ticket, $agent);
                $this->fail('The conversion should have failed.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Forced failure while writing the timeline.', $exception->getMessage());
            } finally {
                TicketTimeline::flushEventListeners();
                TicketTimeline::clearBootedModels();
            }

            $this->assertSame(0, ServiceOrder::query()->count());
            $this->assertSame(0, TicketTimeline::query()->where('ticket_id', $ticket->id)->count());
        });

        // The rolled back conversion gave its number back: the next order is still OS-0001.
        $this->convert($ticket, $this->tokenOf($agent))
            ->assertCreated()
            ->assertJsonPath('data.code', 'OS-0001');

        $this->assertSame(['os_converted'], $this->timelineTypes($ticket));
    }

    public function testFailureAfterTheOrderInsertRollsTheOrderBackSadPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket();

        $this->tenant->run(function () use ($ticket, $agent): void {
            ServiceOrder::created(static function (): void {
                throw new RuntimeException('Forced failure right after the insert.');
            });

            try {
                ServiceOrderConversionService::fromTicket($ticket, $agent);
                $this->fail('The conversion should have failed.');
            } catch (RuntimeException) {
                // Expected.
            } finally {
                ServiceOrder::flushEventListeners();
                ServiceOrder::clearBootedModels();
            }

            $this->assertSame(0, ServiceOrder::query()->count());
            $this->assertSame(0, TicketTimeline::query()->count());
        });
    }

    // ---------------------------------------------------------------- code generation

    public function testCodesAreSequentialAndGapFreeHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);

        $codes = [];

        foreach (range(1, 3) as $ignored) {
            $codes[] = $this->convert($this->ticket(), $token)->assertCreated()->json('data.code');
        }

        $this->assertSame(['OS-0001', 'OS-0002', 'OS-0003'], $codes);
    }

    public function testCancelledOrdersKeepTheirNumberHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $first = $this->convert($this->ticket(), $token)->assertCreated()->json('data.id');

        $this->api('POST', 'service-orders/' . $first . '/cancel', $token, ['reason' => 'Not needed.'])->assertOk();

        $this->convert($this->ticket(), $token)->assertCreated()->assertJsonPath('data.code', 'OS-0002');
    }

    public function testCodeSequencesAreIndependentPerTenantHappyPath(): void
    {
        $other = $this->createTenant();

        $this->convert($this->ticket(), $this->tokenFor(UserRole::AGENT))->assertCreated()->assertJsonPath('data.code', 'OS-0001');
        $this->convert($this->ticket([], $other), $this->tokenFor(UserRole::AGENT, $other), [], $other)
            ->assertCreated()
            ->assertJsonPath('data.code', 'OS-0001');
    }

    public function testCodeSequenceDoesNotCollideWithTicketCodesHappyPath(): void
    {
        $this->convert($this->ticket(), $this->tokenFor(UserRole::AGENT))->assertCreated();

        $ticketSequence = $this->tenant->run(static fn (): int => (int) \Illuminate\Support\Facades\DB::table('ticket_sequences')
            ->where('scope', 'code')->count());

        $this->assertSame(0, $ticketSequence);
    }

    // ---------------------------------------------------------------- scheduling and assignment

    public function testAgentSchedulesAPendingOrderHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket());
        $when = $this->future(3);

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenFor(UserRole::AGENT), [
            'technician_id' => $technician->id,
            'scheduled_for' => $when,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.technician_id', $technician->id)
            ->assertJsonPath('data.scheduled_for', \Carbon\Carbon::parse($when)->utc()->toIso8601String());
    }

    public function testAssignmentWithoutDateKeepsTheOrderPendingHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket());

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenFor(UserRole::ADMIN), [
            'technician_id' => $technician->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.technician_id', $technician->id);
    }

    public function testReschedulingAndReassigningAScheduledOrderHappyPath(): void
    {
        $first = $this->userFor(UserRole::TECHNICIAN);
        $second = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(), [
            'status' => ServiceOrderStatus::SCHEDULED,
            'technician_id' => $first->id,
            'scheduled_for' => now()->utc()->addDay(),
        ]);

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenFor(UserRole::AGENT), [
            'technician_id' => $second->id,
            'scheduled_for' => $this->future(5),
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.technician_id', $second->id);
    }

    public function testScheduleValidationSadPath(): void
    {
        $order = $this->order($this->ticket());
        $token = $this->tokenFor(UserRole::AGENT);
        $url = 'service-orders/' . $order->id . '/schedule';

        $this->api('PUT', $url, $token, [])->assertUnprocessable()->assertJsonValidationErrors(['technician_id']);
        $this->api('PUT', $url, $token, ['technician_id' => 99999])->assertUnprocessable()->assertJsonValidationErrors(['technician_id']);
        $this->api('PUT', $url, $token, ['technician_id' => $this->userFor(UserRole::AGENT)->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['technician_id']);

        $technician = $this->userFor(UserRole::TECHNICIAN);

        $this->api('PUT', $url, $token, ['technician_id' => $technician->id, 'scheduled_for' => now()->utc()->subHour()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors(['scheduled_for']);
        $this->api('PUT', $url, $token, ['technician_id' => $technician->id, 'scheduled_for' => 'tomorrowish'])
            ->assertUnprocessable()->assertJsonValidationErrors(['scheduled_for']);
    }

    public function testTechnicianOfAnotherTenantCannotBeScheduledSadPath(): void
    {
        $other = $this->createTenant();
        $foreign = $this->userFor(UserRole::TECHNICIAN, $other);
        $order = $this->order($this->ticket());

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenFor(UserRole::ADMIN), [
            'technician_id' => $foreign->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['technician_id']);
    }

    /**
     * @return array<string, array{ServiceOrderStatus}>
     */
    public static function nonSchedulableStatuses(): array
    {
        return [
            'in_progress' => [ServiceOrderStatus::IN_PROGRESS],
            'completed' => [ServiceOrderStatus::COMPLETED],
            'cancelled' => [ServiceOrderStatus::CANCELLED],
        ];
    }

    #[DataProvider('nonSchedulableStatuses')]
    public function testOrdersPastSchedulingCannotBeScheduledSadPath(ServiceOrderStatus $status): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(), ['status' => $status]);

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenFor(UserRole::AGENT), [
            'technician_id' => $technician->id,
            'scheduled_for' => $this->future(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesThatCannotSchedule(): array
    {
        return [
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('rolesThatCannotSchedule')]
    public function testRolesWithoutPermissionCannotScheduleSadPath(UserRole $role): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(), ['technician_id' => $technician->id]);

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenOf($technician), [
            'technician_id' => $technician->id,
        ])->assertForbidden();

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenFor($role), [
            'technician_id' => $technician->id,
        ])->assertForbidden();
    }

    public function testAgentOfAnotherDepartmentCannotScheduleSadPath(): void
    {
        $agent = $this->agentIn($this->department());
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(['department_id' => $this->department()->id]));

        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $this->tokenOf($agent), [
            'technician_id' => $technician->id,
        ])->assertForbidden();
    }

    // ---------------------------------------------------------------- listing and visibility

    public function testAdminListsEverythingNewestFirstHappyPath(): void
    {
        $first = $this->order($this->ticket());
        $second = $this->order($this->ticket());

        $response = $this->api('GET', 'service-orders', $this->tokenFor(UserRole::ADMIN))
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->assertSame([$second->id, $first->id], $response->json('data.*.id'));
    }

    public function testTechnicianOnlySeesTheOrdersAssignedToHimHappyPath(): void
    {
        $mine = $this->userFor(UserRole::TECHNICIAN);
        $theirs = $this->userFor(UserRole::TECHNICIAN);
        $own = $this->order($this->ticket(), ['technician_id' => $mine->id]);
        $this->order($this->ticket(), ['technician_id' => $theirs->id]);
        $this->order($this->ticket());

        $response = $this->api('GET', 'service-orders', $this->tokenOf($mine))
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([$own->id], $response->json('data.*.id'));
    }

    public function testTechnicianCannotWidenTheListWithFiltersSadPath(): void
    {
        $mine = $this->userFor(UserRole::TECHNICIAN);
        $theirs = $this->userFor(UserRole::TECHNICIAN);
        $this->order($this->ticket(), ['technician_id' => $theirs->id]);

        $this->api('GET', 'service-orders?technician_id=' . $theirs->id, $this->tokenOf($mine))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function testTechnicianCannotSeeAnotherTechniciansOrderSadPath(): void
    {
        $mine = $this->userFor(UserRole::TECHNICIAN);
        $theirs = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(), ['technician_id' => $theirs->id]);

        $this->api('GET', 'service-orders/' . $order->id, $this->tokenOf($mine))->assertForbidden();
    }

    public function testTechnicianSeesTheInheritedHistoryOfHisOrderHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket();

        $this->tenant->run(static fn () => TicketTimelineService::addInternalNote($ticket, $agent, 'Gate code is 1234.'));

        $id = $this->convert($ticket, $this->tokenOf($agent), ['technician_id' => $technician->id])
            ->assertCreated()->json('data.id');

        $this->api('GET', 'service-orders/' . $id, $this->tokenOf($technician))
            ->assertOk()
            ->assertJsonPath('data.ticket_history.0.content', 'Gate code is 1234.');
    }

    public function testClientOnlySeesHisOwnOrdersHappyPath(): void
    {
        $customer = $this->tenant->run(static fn (): Customer => Customer::factory()->create());
        $client = $this->client($customer);
        $stranger = $this->client();
        $own = $this->order($this->ticket(['customer_id' => $customer->id, 'requester_id' => $client->id]));
        $this->order($this->ticket(['requester_id' => $stranger->id]));
        $this->order($this->ticket());

        $response = $this->api('GET', 'service-orders', $this->tokenOf($client))
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([$own->id], $response->json('data.*.id'));

        $this->api('GET', 'service-orders/' . $own->id, $this->tokenOf($client))
            ->assertOk()
            ->assertJsonPath('data.code', $own->code);
    }

    public function testClientNeverReceivesInternalFieldsNorHistoryHappyPath(): void
    {
        $client = $this->client();
        $ticket = $this->ticket(['requester_id' => $client->id]);
        $order = $this->order($ticket, [
            'ticket_history' => [['type' => 'internal_note', 'content' => 'SECRET-NOTE']],
            'conversion_justification' => 'SECRET-JUSTIFICATION',
            'technical_report' => 'SECRET-REPORT',
        ]);

        $response = $this->api('GET', 'service-orders/' . $order->id, $this->tokenOf($client))->assertOk();

        $content = (string) $response->getContent();

        foreach (['SECRET-NOTE', 'SECRET-JUSTIFICATION', 'SECRET-REPORT'] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }

        $this->assertArrayNotHasKey('ticket_history', $response->json('data'));
    }

    public function testClientCannotSeeSomeoneElsesOrderSadPath(): void
    {
        $client = $this->client();
        $stranger = $this->client();
        $order = $this->order($this->ticket(['requester_id' => $stranger->id]));

        $this->api('GET', 'service-orders/' . $order->id, $this->tokenOf($client))->assertForbidden();
    }

    public function testAgentOnlySeesOrdersOfItsDepartmentsHappyPath(): void
    {
        $mine = $this->department();
        $other = $this->department();
        $agent = $this->agentIn($mine);

        $inDepartment = $this->order($this->ticket(['department_id' => $mine->id]));
        $unrouted = $this->order($this->ticket());
        $foreign = $this->order($this->ticket(['department_id' => $other->id]));

        $response = $this->api('GET', 'service-orders', $this->tokenOf($agent))->assertOk();

        $this->assertEqualsCanonicalizing([$inDepartment->id, $unrouted->id], $response->json('data.*.id'));

        $this->api('GET', 'service-orders/' . $foreign->id, $this->tokenOf($agent))->assertForbidden();
        $this->api('GET', 'service-orders/' . $inDepartment->id, $this->tokenOf($agent))->assertOk();
    }

    public function testShowOfAMissingOrderReturns404SadPath(): void
    {
        $this->api('GET', 'service-orders/99999', $this->tokenFor(UserRole::ADMIN))->assertNotFound();
    }

    public function testListFiltersHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticketA = $this->ticket(['title' => 'Router down']);
        $pending = $this->order($ticketA);
        $scheduled = $this->order($this->ticket(), [
            'status' => ServiceOrderStatus::SCHEDULED,
            'technician_id' => $technician->id,
            'scheduled_for' => now()->utc()->addDays(3),
        ]);
        $cancelled = $this->order($this->ticket(), ['status' => ServiceOrderStatus::CANCELLED]);
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->assertSame([$pending->id], $this->api('GET', 'service-orders?status=pending', $token)->json('data.*.id'));
        $this->assertEqualsCanonicalizing(
            [$pending->id, $scheduled->id],
            $this->api('GET', 'service-orders?status=pending,scheduled', $token)->json('data.*.id'),
        );
        $this->assertSame([$scheduled->id], $this->api('GET', 'service-orders?technician_id=' . $technician->id, $token)->json('data.*.id'));
        $this->assertSame([$pending->id], $this->api('GET', 'service-orders?ticket_id=' . $ticketA->id, $token)->json('data.*.id'));
        $this->assertSame([$pending->id], $this->api('GET', 'service-orders?search=Router', $token)->json('data.*.id'));
        $this->assertSame([$cancelled->id], $this->api('GET', 'service-orders?search=' . $cancelled->code, $token)->json('data.*.id'));
        $this->assertSame(
            [$scheduled->id],
            $this->api('GET', 'service-orders?scheduled_from=' . urlencode(now()->utc()->addDays(2)->toIso8601String()), $token)->json('data.*.id'),
        );
        $this->assertSame([], $this->api('GET', 'service-orders?scheduled_to=' . urlencode(now()->utc()->addDay()->toIso8601String()), $token)->json('data.*.id'));
        $this->api('GET', 'service-orders?per_page=1', $token)->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 3);
    }

    public function testListFilterValidationSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'service-orders?status=bogus', $token)->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->api('GET', 'service-orders?status=pending,bogus', $token)->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->api('GET', 'service-orders?per_page=0', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
        $this->api('GET', 'service-orders?per_page=101', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
        $this->api('GET', 'service-orders?scheduled_from=nope', $token)->assertUnprocessable()->assertJsonValidationErrors(['scheduled_from']);
    }

    // ---------------------------------------------------------------- execution: start, complete, ticket outcome

    public function testTechnicianStartsHisOrderAndTheTicketGoesInProgressHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket();
        $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::SCHEDULED]);

        $this->api('POST', 'service-orders/' . $order->id . '/start', $this->tokenOf($technician))
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.ticket.status', 'in_progress');

        $this->assertNotNull($this->tenant->run(static fn () => ServiceOrder::query()->findOrFail($order->id)->started_at));
        $this->assertSame(TicketStatus::IN_PROGRESS, $this->ticketStatus($ticket));
        $this->assertContains('status_change', $this->timelineTypes($ticket));
    }

    public function testStartingKeepsAnAlreadyInProgressTicketUntouchedHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket(['status' => TicketStatus::IN_PROGRESS]);
        $order = $this->order($ticket, ['technician_id' => $technician->id]);

        $this->api('POST', 'service-orders/' . $order->id . '/start', $this->tokenOf($technician))->assertOk();

        $this->assertSame(['os_started'], $this->timelineTypes($ticket));
    }

    public function testCompletingTheLastActiveOrderResolvesTheTicketHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket(['status' => TicketStatus::IN_PROGRESS]);
        $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS] + $this->completionReady());

        $this->api('POST', 'service-orders/' . $order->id . '/complete', $this->tokenOf($technician), [
            'technical_report' => 'Replaced the fuser unit.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.technical_report', 'Replaced the fuser unit.')
            ->assertJsonPath('data.ticket.status', 'resolved');

        $this->assertSame(TicketStatus::RESOLVED, $this->ticketStatus($ticket));
        $this->assertNotNull($this->tenant->run(static fn () => Ticket::query()->findOrFail($ticket->id)->resolved_at));
        $this->assertNotNull($this->tenant->run(static fn () => ServiceOrder::query()->findOrFail($order->id)->completed_at));
        $this->assertSame(['os_completed', 'status_change'], $this->timelineTypes($ticket));

        $entry = $this->tenant->run(static fn (): TicketTimeline => TicketTimeline::query()
            ->where('ticket_id', $ticket->id)->where('type', 'status_change')->firstOrFail());

        $this->assertSame('in_progress', $entry->metadata['from']);
        $this->assertSame('resolved', $entry->metadata['to']);
        $this->assertSame($technician->id, $entry->author_id);
    }

    /**
     * @return array<string, array{TicketStatus}>
     */
    public static function resolvableTicketStatuses(): array
    {
        return [
            'open' => [TicketStatus::OPEN],
            'in_progress' => [TicketStatus::IN_PROGRESS],
            'waiting_client' => [TicketStatus::WAITING_CLIENT],
            'waiting_part' => [TicketStatus::WAITING_PART],
        ];
    }

    #[DataProvider('resolvableTicketStatuses')]
    public function testEveryOpenTicketStatusIsResolvedWhenTheLastOrderCompletesHappyPath(TicketStatus $status): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket(['status' => $status]);
        $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS] + $this->completionReady());

        $this->api('POST', 'service-orders/' . $order->id . '/complete', $this->tokenOf($technician))->assertOk();

        $this->assertSame(TicketStatus::RESOLVED, $this->ticketStatus($ticket));
    }

    public function testCompletingAnOrderWhileAnotherIsActiveKeepsTheTicketOpenHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket(['status' => TicketStatus::IN_PROGRESS]);
        $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS] + $this->completionReady());
        $this->order($ticket, ['status' => ServiceOrderStatus::PENDING]);

        $this->api('POST', 'service-orders/' . $order->id . '/complete', $this->tokenOf($technician))->assertOk();

        $this->assertSame(TicketStatus::IN_PROGRESS, $this->ticketStatus($ticket));
        $this->assertSame(['os_completed'], $this->timelineTypes($ticket));
    }

    public function testCompletingWithOnlyCancelledSiblingsStillResolvesTheTicketHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket(['status' => TicketStatus::IN_PROGRESS]);
        $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS] + $this->completionReady());
        $this->order($ticket, ['status' => ServiceOrderStatus::CANCELLED]);

        $this->api('POST', 'service-orders/' . $order->id . '/complete', $this->tokenOf($technician))->assertOk();

        $this->assertSame(TicketStatus::RESOLVED, $this->ticketStatus($ticket));
    }

    public function testCompletionNeverReopensOrChangesAClosedOrResolvedTicketHappyPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);

        foreach ([TicketStatus::RESOLVED, TicketStatus::CLOSED] as $status) {
            $ticket = $this->ticket(['status' => $status]);
            $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS] + $this->completionReady());

            $this->api('POST', 'service-orders/' . $order->id . '/complete', $this->tokenOf($technician))->assertOk();

            $this->assertSame($status, $this->ticketStatus($ticket));
            $this->assertSame(['os_completed'], $this->timelineTypes($ticket));
        }
    }

    public function testCompletionIsAtomicWhenTheTicketUpdateFailsSadPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $ticket = $this->ticket(['status' => TicketStatus::IN_PROGRESS]);
        $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS] + $this->completionReady());

        $this->tenant->run(function () use ($order, $technician): void {
            TicketTimeline::creating(static function (): void {
                throw new RuntimeException('Forced failure.');
            });

            try {
                \App\Services\Domain\ServiceOrderService::complete($order, $technician);
                $this->fail('Completion should have failed.');
            } catch (RuntimeException) {
                // Expected.
            } finally {
                TicketTimeline::flushEventListeners();
                TicketTimeline::clearBootedModels();
            }
        });

        $this->assertSame(ServiceOrderStatus::IN_PROGRESS, $this->tenant->run(static fn () => ServiceOrder::query()->findOrFail($order->id)->status));
        $this->assertSame(TicketStatus::IN_PROGRESS, $this->ticketStatus($ticket));
        $this->assertSame([], $this->timelineTypes($ticket));
    }

    public function testCompletionRequiresTheOrderToBeInProgressSadPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $token = $this->tokenOf($technician);

        foreach ([ServiceOrderStatus::PENDING, ServiceOrderStatus::SCHEDULED, ServiceOrderStatus::CANCELLED] as $status) {
            $order = $this->order($this->ticket(), ['technician_id' => $technician->id, 'status' => $status]);

            $this->api('POST', 'service-orders/' . $order->id . '/complete', $token)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['status']);
        }

        $completed = $this->order($this->ticket(), ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::COMPLETED]);

        $this->api('POST', 'service-orders/' . $completed->id . '/complete', $token)->assertStatus(409);
    }

    public function testStartingRequiresPendingOrScheduledSadPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $token = $this->tokenOf($technician);

        foreach ([ServiceOrderStatus::IN_PROGRESS, ServiceOrderStatus::CANCELLED] as $status) {
            $order = $this->order($this->ticket(), ['technician_id' => $technician->id, 'status' => $status]);

            $this->api('POST', 'service-orders/' . $order->id . '/start', $token)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['status']);
        }

        $completed = $this->order($this->ticket(), ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::COMPLETED]);

        $this->api('POST', 'service-orders/' . $completed->id . '/start', $token)->assertStatus(409);
    }

    public function testCompleteValidatesTheReportSadPath(): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(), ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS]);

        $this->api('POST', 'service-orders/' . $order->id . '/complete', $this->tokenOf($technician), [
            'technical_report' => str_repeat('a', 20001),
        ])->assertUnprocessable()->assertJsonValidationErrors(['technical_report']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function executionActions(): array
    {
        return ['start' => ['start'], 'complete' => ['complete']];
    }

    #[DataProvider('executionActions')]
    public function testAnotherTechnicianCannotExecuteTheOrderSadPath(string $action): void
    {
        $owner = $this->userFor(UserRole::TECHNICIAN);
        $intruder = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(), ['technician_id' => $owner->id, 'status' => ServiceOrderStatus::IN_PROGRESS]);

        $this->api('POST', 'service-orders/' . $order->id . '/' . $action, $this->tokenOf($intruder))->assertForbidden();

        $this->assertSame(ServiceOrderStatus::IN_PROGRESS, $this->tenant->run(static fn () => ServiceOrder::query()->findOrFail($order->id)->status));
    }

    #[DataProvider('executionActions')]
    public function testNonTechnicianRolesCannotExecuteSadPath(string $action): void
    {
        $technician = $this->userFor(UserRole::TECHNICIAN);
        $order = $this->order($this->ticket(), ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS]);

        foreach ([UserRole::ADMIN, UserRole::AGENT, UserRole::CLIENT] as $role) {
            $this->api('POST', 'service-orders/' . $order->id . '/' . $action, $this->tokenFor($role))->assertForbidden();
        }
    }

    #[DataProvider('executionActions')]
    public function testExecutionOfAnUnassignedOrderIsForbiddenSadPath(string $action): void
    {
        $order = $this->order($this->ticket(), ['status' => ServiceOrderStatus::IN_PROGRESS]);

        $this->api('POST', 'service-orders/' . $order->id . '/' . $action, $this->tokenFor(UserRole::TECHNICIAN))->assertForbidden();
    }

    // ---------------------------------------------------------------- cancel

    public function testAgentCancelsAnActiveOrderHappyPath(): void
    {
        $agent = $this->userFor(UserRole::AGENT);
        $ticket = $this->ticket(['status' => TicketStatus::IN_PROGRESS]);
        $order = $this->order($ticket);

        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $this->tokenOf($agent), ['reason' => 'Customer solved it.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Customer solved it.');

        $this->assertSame(TicketStatus::IN_PROGRESS, $this->ticketStatus($ticket));
        $this->assertSame(['os_cancelled'], $this->timelineTypes($ticket));

        $entry = $this->tenant->run(static fn (): TicketTimeline => TicketTimeline::query()->where('ticket_id', $ticket->id)->firstOrFail());

        $this->assertSame('Customer solved it.', $entry->metadata['reason']);
        $this->assertSame($agent->id, $entry->author_id);
        $this->assertTrue($entry->is_internal);
    }

    #[DataProvider('activeStatuses')]
    public function testEveryActiveStatusCanBeCancelledHappyPath(ServiceOrderStatus $status): void
    {
        $order = $this->order($this->ticket(), ['status' => $status]);

        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $this->tokenFor(UserRole::ADMIN), ['reason' => 'Because.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    #[DataProvider('finalStatuses')]
    public function testFinishedOrdersCannotBeCancelledSadPath(ServiceOrderStatus $status): void
    {
        $order = $this->order($this->ticket(), ['status' => $status]);

        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $this->tokenFor(UserRole::ADMIN), ['reason' => 'Because.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function testCancelRequiresAReasonSadPath(): void
    {
        $order = $this->order($this->ticket());
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $token, [])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $token, ['reason' => str_repeat('a', 2001)])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesThatCannotCancel(): array
    {
        return [
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    #[DataProvider('rolesThatCannotCancel')]
    public function testRolesWithoutPermissionCannotCancelSadPath(UserRole $role): void
    {
        $user = $this->userFor($role);
        $order = $this->order($this->ticket(['requester_id' => $user->id]), ['technician_id' => $user->id]);

        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $this->tokenOf($user), ['reason' => 'No.'])->assertForbidden();
    }

    public function testAgentOfAnotherDepartmentCannotCancelSadPath(): void
    {
        $agent = $this->agentIn($this->department());
        $order = $this->order($this->ticket(['department_id' => $this->department()->id]));

        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $this->tokenOf($agent), ['reason' => 'No.'])->assertForbidden();
    }

    public function testCancelledOrderAllowsANewConversionWithoutJustificationHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $ticket = $this->ticket();
        $id = $this->convert($ticket, $token)->assertCreated()->json('data.id');

        $this->api('POST', 'service-orders/' . $id . '/cancel', $token, ['reason' => 'Wrong address.'])->assertOk();

        $this->convert($ticket, $token)->assertCreated()->assertJsonPath('data.code', 'OS-0002');
    }

    // ---------------------------------------------------------------- 401 / subscription / tenant isolation

    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'service-orders'],
            'show' => ['GET', 'service-orders/1'],
            'convert' => ['POST', 'tickets/1/service-orders'],
            'schedule' => ['PUT', 'service-orders/1/schedule'],
            'start' => ['POST', 'service-orders/1/start'],
            'complete' => ['POST', 'service-orders/1/complete'],
            'cancel' => ['POST', 'service-orders/1/cancel'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function testEveryRouteRequiresAuthenticationSadPath(string $method, string $uri): void
    {
        $this->api($method, $uri, null)->assertUnauthorized();
    }

    public function testRequestsWithoutATenantAreRejectedSadPath(): void
    {
        $this->getJson('/api/tenant/service-orders')->assertNotFound();
    }

    public function testExpiredSubscriptionBlocksWritesButKeepsReadsHappyPath(): void
    {
        $expired = $this->createTenant(['paid_until' => now()->utc()->subDays(10)]);
        $technician = $this->userFor(UserRole::TECHNICIAN, $expired);
        $ticket = $this->ticket([], $expired);
        $order = $this->order($ticket, ['technician_id' => $technician->id, 'status' => ServiceOrderStatus::IN_PROGRESS], $expired);
        $admin = $this->tokenFor(UserRole::ADMIN, $expired);

        $this->api('GET', 'service-orders', $admin, [], $expired)->assertOk();
        $this->api('GET', 'service-orders/' . $order->id, $admin, [], $expired)->assertOk();

        $this->convert($this->ticket([], $expired), $admin, [], $expired)
            ->assertForbidden()
            ->assertJsonPath('error', 'SUBSCRIPTION_READ_ONLY');
        $this->api('PUT', 'service-orders/' . $order->id . '/schedule', $admin, ['technician_id' => $technician->id], $expired)->assertForbidden();
        $this->api('POST', 'service-orders/' . $order->id . '/cancel', $admin, ['reason' => 'x'], $expired)->assertForbidden();
        $this->api('POST', 'service-orders/' . $order->id . '/complete', $this->tokenOf($technician, $expired), [], $expired)
            ->assertForbidden()
            ->assertJsonPath('error', 'SUBSCRIPTION_READ_ONLY');

        $this->assertSame(1, $this->orderCount($expired));
        $this->assertSame(ServiceOrderStatus::IN_PROGRESS, $expired->run(static fn () => ServiceOrder::query()->findOrFail($order->id)->status));
    }

    public function testOrdersOfAnotherTenantAreInvisibleSadPath(): void
    {
        $other = $this->createTenant();
        $foreignOrder = $this->order($this->ticket([], $other), [], $other);
        $adminOfOther = $this->tokenFor(UserRole::ADMIN, $other);

        $this->api('GET', 'service-orders', $this->tokenFor(UserRole::ADMIN))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Same numeric id may exist locally; make sure the foreign order is not reachable by id either.
        $this->assertSame(0, $this->orderCount());
        $this->api('GET', 'service-orders/' . $foreignOrder->id, $this->tokenFor(UserRole::ADMIN))->assertNotFound();
        $this->api('GET', 'service-orders', $adminOfOther, [], $other)->assertOk()->assertJsonCount(1, 'data');
    }

    public function testTokenOfAnotherTenantCannotBeUsedSadPath(): void
    {
        $other = $this->createTenant();
        $foreignToken = $this->tokenFor(UserRole::ADMIN, $other);
        $ticket = $this->ticket();

        $this->convert($ticket, $foreignToken)->assertUnauthorized();
        $this->api('GET', 'service-orders', $foreignToken)->assertUnauthorized();
        $this->assertSame(0, $this->orderCount());
    }

    public function testCannotConvertATicketOfAnotherTenantSadPath(): void
    {
        $other = $this->createTenant();
        $foreignTicket = $this->ticket([], $other);

        $this->convert($foreignTicket, $this->tokenFor(UserRole::ADMIN))->assertNotFound();

        $this->assertSame(0, $this->orderCount($other));
    }

    // ---------------------------------------------------------------- enum, model and wiring

    public function testStatusEnumValuesMatchTheSpecHappyPath(): void
    {
        $this->assertEqualsCanonicalizing(
            ['pending', 'scheduled', 'in_progress', 'completed', 'cancelled'],
            ServiceOrderStatus::values(),
        );
        $this->assertEqualsCanonicalizing(['pending', 'scheduled', 'in_progress'], ServiceOrderStatus::activeValues());
    }

    public function testStatusTransitionsHappyAndSadPath(): void
    {
        $this->assertTrue(ServiceOrderStatus::PENDING->canTransitionTo(ServiceOrderStatus::SCHEDULED));
        $this->assertTrue(ServiceOrderStatus::SCHEDULED->canTransitionTo(ServiceOrderStatus::IN_PROGRESS));
        $this->assertTrue(ServiceOrderStatus::IN_PROGRESS->canTransitionTo(ServiceOrderStatus::COMPLETED));
        $this->assertFalse(ServiceOrderStatus::PENDING->canTransitionTo(ServiceOrderStatus::COMPLETED));
        $this->assertFalse(ServiceOrderStatus::COMPLETED->canTransitionTo(ServiceOrderStatus::IN_PROGRESS));
        $this->assertFalse(ServiceOrderStatus::CANCELLED->canTransitionTo(ServiceOrderStatus::PENDING));
        $this->assertTrue(ServiceOrderStatus::COMPLETED->isFinal());
        $this->assertTrue(ServiceOrderStatus::CANCELLED->isFinal());
        $this->assertTrue(ServiceOrderStatus::PENDING->isActive());
        $this->assertFalse(ServiceOrderStatus::CANCELLED->isActive());
    }

    public function testStatusColumnIsAPlainVarcharHappyPath(): void
    {
        $type = $this->tenant->run(static fn (): string => (string) \Illuminate\Support\Facades\DB::selectOne(
            "select data_type from information_schema.columns where table_schema = current_schema() and table_name = 'service_orders' and column_name = 'status'",
        )->data_type);

        $this->assertSame('character varying', $type);
    }

    public function testServiceOrdersAreRegisteredAsAttachablesHappyPath(): void
    {
        $this->assertSame(ServiceOrder::class, config('attachments.attachables.service_order'));
        $this->assertSame(ServiceOrder::class, Relation::getMorphedModel('service_order'));
    }

    public function testDeletingTheTicketRemovesItsOrdersHappyPath(): void
    {
        $ticket = $this->ticket();
        $this->order($ticket);

        $this->api('DELETE', 'tickets/' . $ticket->id, $this->tokenFor(UserRole::ADMIN))->assertOk();

        $this->assertSame(0, $this->orderCount());
    }

    public function testExistingRolesNeedNoNewPermissionsHappyPath(): void
    {
        $permissions = array_map(static fn ($permission): string => $permission->value, UserRole::TECHNICIAN->permissions());

        $this->assertContains('service-orders.view-assigned', $permissions);
        $this->assertContains('service-orders.execute', $permissions);
        $this->assertNotContains('service-orders.view-any', $permissions);
        $this->assertNotContains('service-orders.assign', $permissions);
        $this->assertNotContains('service-orders.cancel', $permissions);
    }
}
