<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TicketStatus;
use App\Events\TicketStatusChanged;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Services\Domain\TicketStatusTransitionService;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class TicketStatusTransitionTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    /**
     * @return array<string, array{TicketStatus, TicketStatus, bool}>
     */
    public static function transitionMatrix(): array
    {
        $allowed = [
            'open' => ['in_progress', 'waiting_client', 'waiting_part', 'resolved', 'closed'],
            'in_progress' => ['waiting_client', 'waiting_part', 'resolved', 'closed'],
            'waiting_client' => ['in_progress', 'resolved', 'closed'],
            'waiting_part' => ['in_progress', 'resolved', 'closed'],
            'resolved' => ['in_progress', 'closed'],
            'closed' => [],
        ];

        $cases = [];

        foreach (TicketStatus::cases() as $from) {
            foreach (TicketStatus::cases() as $to) {
                $cases[$from->value . ' -> ' . $to->value] = [
                    $from,
                    $to,
                    in_array($to->value, $allowed[$from->value], true),
                ];
            }
        }

        return $cases;
    }

    #[DataProvider('transitionMatrix')]
    public function testEnumTransitionMatrix(TicketStatus $from, TicketStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    #[DataProvider('transitionMatrix')]
    public function testServiceAppliesOnlyValidTransitions(TicketStatus $from, TicketStatus $to, bool $allowed): void
    {
        Event::fake([TicketStatusChanged::class]);

        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->status($from)->create());

        $transition = fn (): Ticket => $this->tenant->run(
            static fn (): Ticket => TicketStatusTransitionService::transition($ticket, $to),
        );

        if (!$allowed) {
            try {
                $transition();
                $this->fail('The transition should have been rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('status', $exception->errors());
            }

            Event::assertNotDispatched(TicketStatusChanged::class);
            $this->assertSame($from, $this->tenant->run(static fn (): TicketStatus => $ticket->fresh()->status));

            return;
        }

        $this->assertSame($to, $transition()->status);
        Event::assertDispatched(
            TicketStatusChanged::class,
            static fn (TicketStatusChanged $event): bool => $event->from === $from && $event->to === $to,
        );
    }

    public function testWaitingStatesAreIdentifiedHappyPath(): void
    {
        $this->assertTrue(TicketStatus::WAITING_CLIENT->isWaiting());
        $this->assertTrue(TicketStatus::WAITING_PART->isWaiting());
        $this->assertFalse(TicketStatus::OPEN->isWaiting());
        $this->assertTrue(TicketStatus::CLOSED->isFinal());
        $this->assertFalse(TicketStatus::RESOLVED->isFinal());
    }

    public function testResolvingAndClosingSetTimestampsHappyPath(): void
    {
        $this->tenant->run(function (): void {
            $ticket = Ticket::factory()->status(TicketStatus::IN_PROGRESS)->create();

            $resolved = TicketStatusTransitionService::transition($ticket, TicketStatus::RESOLVED);

            $this->assertNotNull($resolved->resolved_at);
            $this->assertNull($resolved->closed_at);

            $closed = TicketStatusTransitionService::transition($resolved, TicketStatus::CLOSED);

            $this->assertNotNull($closed->closed_at);
            $this->assertNotNull($closed->resolved_at);
        });
    }

    public function testReopeningAResolvedTicketClearsResolutionDateHappyPath(): void
    {
        $this->tenant->run(function (): void {
            $ticket = Ticket::factory()->status(TicketStatus::OPEN)->create();

            $resolved = TicketStatusTransitionService::transition($ticket, TicketStatus::RESOLVED);
            $reopened = TicketStatusTransitionService::transition($resolved, TicketStatus::IN_PROGRESS);

            $this->assertNull($reopened->resolved_at);
            $this->assertSame(TicketStatus::IN_PROGRESS, $reopened->status);
        });
    }
}
