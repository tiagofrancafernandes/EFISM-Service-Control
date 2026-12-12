<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SlaState;
use App\Enums\TenantStatus;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TimelineEntryType;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\SlaPolicy;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Services\Domain\SlaEnrollmentService;
use App\Services\Domain\SlaSettingsService;
use App\Services\Domain\SlaStateService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

/**
 * Business hours are the application defaults: Monday to Friday, 08:00-18:00 in America/Sao_Paulo (UTC-3).
 *
 * Calendar (2026): Sat 12 Dec, Mon 14 Dec, Tue 15 Dec, Wed 16 Dec. "Monday 09:00 local" is 12:00 UTC.
 */
class SlaEngineTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        SlaSettingsService::flush();
        $this->tenant = $this->createTenant();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        SlaSettingsService::flush();

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function policy(array $attributes = [], ?Tenant $tenant = null): SlaPolicy
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): SlaPolicy => SlaPolicy::factory()->create($attributes));
    }

    private function customerId(?Tenant $tenant = null): int
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): int => Customer::factory()->create()->id);
    }

    /**
     * Opens a ticket through the API as an admin.
     *
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed> the ticket resource payload
     */
    private function openTicket(array $extra = [], ?string $token = null, ?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant;
        $token ??= $this->tokenFor(UserRole::ADMIN, $tenant);

        $response = $this->api('POST', 'tickets', $token, array_merge([
            'title' => 'Printer down',
            'description' => 'The printer does not start',
            'customer_id' => $this->customerId($tenant),
        ], $extra), $tenant)->assertCreated();

        return $response->json('data');
    }

    private function show(int $ticketId, string $token): array
    {
        return $this->api('GET', 'tickets/' . $ticketId, $token)->assertOk()->json('data');
    }

    private function changeStatus(int $ticketId, string $token, string $status): void
    {
        $this->api('POST', 'tickets/' . $ticketId . '/status', $token, ['status' => $status])->assertOk();
    }

    private function utc(?string $iso): ?string
    {
        if ($iso === null) {
            return null;
        }

        return CarbonImmutable::parse($iso)->utc()->format('Y-m-d H:i');
    }

    private function moveClockTo(string $utcMoment): void
    {
        $this->travelTo(CarbonImmutable::parse($utcMoment, 'UTC'));
    }

    // ---------------------------------------------------------------- enrollment

    public function testTicketIsFramedInTheDefaultPolicyHappyPath(): void
    {
        $default = $this->policy(['is_default' => true, 'first_response_minutes' => 240, 'resolution_minutes' => 600]);

        $ticket = $this->openTicket();

        $this->assertSame($default->id, $ticket['sla_policy_id']);
        // Monday 09:00 local + 4h = 13:00 local; + 10h = Tuesday 09:00 local.
        $this->assertSame('2026-12-14 16:00', $this->utc($ticket['sla_first_response_due_at']));
        $this->assertSame('2026-12-15 12:00', $this->utc($ticket['sla_resolution_due_at']));
        $this->assertNull($ticket['sla_paused_at']);
        $this->assertSame('ok', $ticket['sla_state']);
        $this->assertSame(240, $ticket['sla_first_response_remaining_minutes']);
        $this->assertSame(600, $ticket['sla_remaining_minutes']);
    }

    public function testPolicyOfTheTicketPriorityWinsOverTheDefaultHappyPath(): void
    {
        $this->policy(['is_default' => true]);
        $urgent = $this->policy([
            'priority' => TicketPriority::CRITICAL,
            'first_response_minutes' => 120,
            'resolution_minutes' => 480,
        ]);

        $ticket = $this->openTicket(['priority' => 'critical']);

        $this->assertSame($urgent->id, $ticket['sla_policy_id']);
        $this->assertSame('2026-12-14 14:00', $this->utc($ticket['sla_first_response_due_at']));
        $this->assertSame('2026-12-14 20:00', $this->utc($ticket['sla_resolution_due_at']));
    }

    public function testExplicitPolicyWinsOverPriorityAndDefaultHappyPath(): void
    {
        $this->policy(['is_default' => true]);
        $this->policy(['priority' => TicketPriority::MEDIUM]);
        $chosen = $this->policy(['first_response_minutes' => 60, 'resolution_minutes' => 120]);

        $ticket = $this->openTicket(['sla_policy_id' => $chosen->id]);

        $this->assertSame($chosen->id, $ticket['sla_policy_id']);
        $this->assertSame('2026-12-14 13:00', $this->utc($ticket['sla_first_response_due_at']));
        $this->assertSame('2026-12-14 14:00', $this->utc($ticket['sla_resolution_due_at']));
    }

    public function testInactivePolicyOfTheTicketPriorityIsIgnoredSadPath(): void
    {
        $default = $this->policy(['is_default' => true]);
        $this->policy(['priority' => TicketPriority::MEDIUM, 'is_active' => false]);

        $this->assertSame($default->id, $this->openTicket()['sla_policy_id']);
    }

    public function testMissingDefaultPolicyLeavesTheTicketWithoutSlaSadPath(): void
    {
        $ticket = $this->openTicket();

        $this->assertNull($ticket['sla_policy_id']);
        $this->assertNull($ticket['sla_first_response_due_at']);
        $this->assertNull($ticket['sla_resolution_due_at']);
        $this->assertSame('none', $ticket['sla_state']);
        $this->assertNull($ticket['sla_remaining_minutes']);
    }

    public function testTenantWithoutDefaultAndWithoutMatchingPriorityLeavesTheTicketWithoutSlaSadPath(): void
    {
        $this->policy(['priority' => TicketPriority::HIGH]);

        $ticket = $this->openTicket(['priority' => 'low']);

        $this->assertNull($ticket['sla_policy_id']);
        $this->assertSame('none', $ticket['sla_state']);
    }

    public function testTicketOpenedOutsideBusinessHoursStartsAtTheNextOpeningHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 120, 'resolution_minutes' => 600]);

        // Saturday 09:00 local.
        $this->moveClockTo('2026-12-12 12:00');
        $saturday = $this->openTicket();

        // Monday 08:00 local + 2h = 10:00 local = 13:00 UTC; + 10h = Monday 18:00 local (end of the day, no rollover).
        $this->assertSame('2026-12-14 13:00', $this->utc($saturday['sla_first_response_due_at']));
        $this->assertSame('2026-12-14 21:00', $this->utc($saturday['sla_resolution_due_at']));

        // Friday 17:30 local (20:30 UTC), 120 minutes: 30 on Friday, 90 on Monday.
        $this->moveClockTo('2026-12-11 20:30');
        $friday = $this->openTicket();
        $this->assertSame('2026-12-14 12:30', $this->utc($friday['sla_first_response_due_at']));
    }

    public function testBusinessHoursOfTheTenantDriveTheDeadlinesHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 120, 'resolution_minutes' => 240]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'UTC',
            'working_days' => [1, 2, 3, 4, 5],
            'start_time' => '14:00',
            'end_time' => '16:00',
        ])->assertOk();

        // Monday 12:00 UTC is before the 14:00 opening: starts at 14:00, 2h fit today, 2h tomorrow.
        $ticket = $this->openTicket([], $token);

        $this->assertSame('2026-12-14 16:00', $this->utc($ticket['sla_first_response_due_at']));
        $this->assertSame('2026-12-15 16:00', $this->utc($ticket['sla_resolution_due_at']));
    }

    public function testClientCannotChooseThePolicySadPath(): void
    {
        $policy = $this->policy(['is_default' => true]);
        $customerId = $this->customerId();
        $client = $this->tenant->run(static function () use ($customerId) {
            $user = \App\Models\User::factory()->create(['customer_id' => $customerId]);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });

        $this->api('POST', 'tickets', $this->tokenOf($client), [
            'title' => 'Help',
            'description' => 'Need help',
            'sla_policy_id' => $policy->id,
        ])->assertForbidden();

        $this->assertSame(0, $this->tenant->run(static fn (): int => Ticket::query()->count()));
    }

    public function testClientTicketStillGetsTheDefaultPolicyHappyPath(): void
    {
        $default = $this->policy(['is_default' => true]);
        $customerId = $this->customerId();
        $client = $this->tenant->run(static function () use ($customerId) {
            $user = \App\Models\User::factory()->create(['customer_id' => $customerId]);
            $user->assignRole(UserRole::CLIENT->value);

            return $user;
        });

        $response = $this->api('POST', 'tickets', $this->tokenOf($client), ['title' => 'Help', 'description' => 'Need help'])
            ->assertCreated();

        $this->assertSame($default->id, $response->json('data.sla_policy_id'));
    }

    public function testInvalidPolicyChoiceIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $inactive = $this->policy(['is_active' => true, 'name' => 'Inactive']);
        $this->tenant->run(static fn () => $inactive->update(['is_active' => false]));
        $payload = ['title' => 'T', 'description' => 'D', 'customer_id' => $this->customerId()];

        $this->api('POST', 'tickets', $token, $payload + ['sla_policy_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['sla_policy_id']);
        $this->api('POST', 'tickets', $token, $payload + ['sla_policy_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors(['sla_policy_id']);
        $this->api('POST', 'tickets', $token, $payload + ['sla_policy_id' => 'abc'])
            ->assertUnprocessable()->assertJsonValidationErrors(['sla_policy_id']);
    }

    // ---------------------------------------------------------------- pause and resume

    /**
     * @return array<string, array{string}>
     */
    public static function waitingStatuses(): array
    {
        return [
            'waiting_client' => ['waiting_client'],
            'waiting_part' => ['waiting_part'],
        ];
    }

    #[DataProvider('waitingStatuses')]
    public function testWaitingStatusPausesAndResumingAddsThePausedBusinessTimeHappyPath(string $waiting): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 240, 'resolution_minutes' => 600]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        // Monday 11:00 local: paused.
        $this->moveClockTo('2026-12-14 14:00');
        $this->changeStatus($ticket['id'], $token, $waiting);

        $paused = $this->show($ticket['id'], $token);
        $this->assertSame('2026-12-14 14:00', $this->utc($paused['sla_paused_at']));
        $this->assertSame('paused', $paused['sla_state']);
        $this->assertSame(120, $paused['sla_first_response_remaining_minutes'], 'The remaining time is frozen at the pause.');

        // Time passes while paused: the frozen value does not move.
        $this->moveClockTo('2026-12-14 16:30');
        $this->assertSame(120, $this->show($ticket['id'], $token)['sla_first_response_remaining_minutes']);

        // Monday 14:00 local: resumed after 3 business hours.
        $this->moveClockTo('2026-12-14 17:00');
        $this->changeStatus($ticket['id'], $token, 'in_progress');

        $resumed = $this->show($ticket['id'], $token);
        $this->assertNull($resumed['sla_paused_at']);
        $this->assertSame('2026-12-14 19:00', $this->utc($resumed['sla_first_response_due_at']));
        $this->assertSame('2026-12-15 15:00', $this->utc($resumed['sla_resolution_due_at']));
        $this->assertSame('ok', $resumed['sla_state']);
        $this->assertSame(180, $this->tenant->run(static fn (): int => Ticket::query()->findOrFail($ticket['id'])->sla_paused_minutes));
    }

    public function testMultiplePausesAccumulateHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 60, 'resolution_minutes' => 600]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);
        $this->assertSame('2026-12-15 12:00', $this->utc($ticket['sla_resolution_due_at']));

        // First pause: Monday 11:00 -> 14:00 local (180 min).
        $this->moveClockTo('2026-12-14 14:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_client');
        $this->moveClockTo('2026-12-14 17:00');
        $this->changeStatus($ticket['id'], $token, 'in_progress');
        $this->assertSame('2026-12-15 15:00', $this->utc($this->show($ticket['id'], $token)['sla_resolution_due_at']));

        // Second pause: Tuesday 10:00 -> 10:30 local (30 min).
        $this->moveClockTo('2026-12-15 13:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_part');
        $this->moveClockTo('2026-12-15 13:30');
        $this->changeStatus($ticket['id'], $token, 'in_progress');
        $this->assertSame('2026-12-15 15:30', $this->utc($this->show($ticket['id'], $token)['sla_resolution_due_at']));

        // Third pause crosses the night: Tuesday 17:00 local -> Wednesday 09:00 local = 60 + 60 business minutes.
        $this->moveClockTo('2026-12-15 20:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_client');
        $this->moveClockTo('2026-12-16 12:00');
        $this->changeStatus($ticket['id'], $token, 'in_progress');

        $final = $this->show($ticket['id'], $token);
        $this->assertSame('2026-12-15 17:30', $this->utc($final['sla_resolution_due_at']));
        $this->assertSame(330, $this->tenant->run(static fn (): int => Ticket::query()->findOrFail($ticket['id'])->sla_paused_minutes));
    }

    public function testPausingOutsideBusinessHoursCostsNothingHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 60, 'resolution_minutes' => 600]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);
        $dueBefore = $this->utc($ticket['sla_resolution_due_at']);

        // Monday 20:00 local -> Tuesday 06:00 local: no business time elapsed.
        $this->moveClockTo('2026-12-14 23:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_client');
        $this->moveClockTo('2026-12-15 09:00');
        $this->changeStatus($ticket['id'], $token, 'in_progress');

        $this->assertSame($dueBefore, $this->utc($this->show($ticket['id'], $token)['sla_resolution_due_at']));
    }

    public function testAnsweredTicketKeepsItsFirstResponseDeadlineAfterAPauseHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 240, 'resolution_minutes' => 600]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->moveClockTo('2026-12-14 13:00');
        $this->api('POST', 'tickets/' . $ticket['id'] . '/replies', $token, ['content' => 'We are on it'])->assertCreated();

        $this->moveClockTo('2026-12-14 14:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_client');
        $this->moveClockTo('2026-12-14 15:00');
        $this->changeStatus($ticket['id'], $token, 'in_progress');

        $after = $this->show($ticket['id'], $token);
        $this->assertSame('2026-12-14 16:00', $this->utc($after['sla_first_response_due_at']));
        $this->assertSame('2026-12-15 13:00', $this->utc($after['sla_resolution_due_at']));
        $this->assertNull($after['sla_first_response_remaining_minutes']);
    }

    public function testResolvingWhilePausedStopsThePauseAndKeepsTheStateHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 60, 'resolution_minutes' => 600]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->moveClockTo('2026-12-14 14:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_client');
        $this->moveClockTo('2026-12-14 16:00');
        $this->changeStatus($ticket['id'], $token, 'resolved');

        $resolved = $this->show($ticket['id'], $token);
        $this->assertNull($resolved['sla_paused_at']);
        $this->assertSame('2026-12-15 14:00', $this->utc($resolved['sla_resolution_due_at']));
        $this->assertNull($resolved['sla_remaining_minutes']);
    }

    public function testPausingATicketWithoutSlaDoesNothingSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->changeStatus($ticket['id'], $token, 'waiting_client');
        $this->changeStatus($ticket['id'], $token, 'in_progress');

        $after = $this->show($ticket['id'], $token);
        $this->assertNull($after['sla_paused_at']);
        $this->assertSame('none', $after['sla_state']);
    }

    public function testOpenToInProgressDoesNotTouchTheClockHappyPath(): void
    {
        $this->policy(['is_default' => true]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->changeStatus($ticket['id'], $token, 'in_progress');

        $after = $this->show($ticket['id'], $token);
        $this->assertNull($after['sla_paused_at']);
        $this->assertSame($ticket['sla_resolution_due_at'], $after['sla_resolution_due_at']);
    }

    // ---------------------------------------------------------------- priority change

    public function testPriorityChangeMovesTheTicketToAnotherPolicyHappyPath(): void
    {
        $default = $this->policy(['is_default' => true, 'first_response_minutes' => 240, 'resolution_minutes' => 600]);
        $urgent = $this->policy([
            'priority' => TicketPriority::CRITICAL,
            'first_response_minutes' => 120,
            'resolution_minutes' => 480,
        ]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);
        $this->assertSame($default->id, $ticket['sla_policy_id']);

        $this->moveClockTo('2026-12-14 13:00');
        $updated = $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['priority' => 'critical'])
            ->assertOk()->json('data');

        // Deadlines restart from the opening date (Monday 09:00 local), not from the change.
        $this->assertSame($urgent->id, $updated['sla_policy_id']);
        $this->assertSame('2026-12-14 14:00', $this->utc($updated['sla_first_response_due_at']));
        $this->assertSame('2026-12-14 20:00', $this->utc($updated['sla_resolution_due_at']));

        // Back to a priority without own policy: the default again.
        $back = $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['priority' => 'low'])->assertOk()->json('data');
        $this->assertSame($default->id, $back['sla_policy_id']);
        $this->assertSame('2026-12-15 12:00', $this->utc($back['sla_resolution_due_at']));
    }

    public function testPriorityChangeKeepsThePausedTimeHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 240, 'resolution_minutes' => 600]);
        $this->policy(['priority' => TicketPriority::CRITICAL, 'first_response_minutes' => 120, 'resolution_minutes' => 480]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->moveClockTo('2026-12-14 14:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_client');
        $this->moveClockTo('2026-12-14 15:00');
        $this->changeStatus($ticket['id'], $token, 'in_progress');

        $updated = $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['priority' => 'critical'])->assertOk()->json('data');

        // 09:00 local + 120 + 60 paused = 12:00 local; + 480 + 60 = 18:00 local (end of the day, no rollover).
        $this->assertSame('2026-12-14 15:00', $this->utc($updated['sla_first_response_due_at']));
        $this->assertSame('2026-12-14 21:00', $this->utc($updated['sla_resolution_due_at']));
    }

    public function testPriorityChangeWhilePausedKeepsTheTicketPausedHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 240, 'resolution_minutes' => 600]);
        $this->policy(['priority' => TicketPriority::CRITICAL, 'first_response_minutes' => 120, 'resolution_minutes' => 480]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->moveClockTo('2026-12-14 14:00');
        $this->changeStatus($ticket['id'], $token, 'waiting_client');

        $updated = $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['priority' => 'critical'])->assertOk()->json('data');

        $this->assertSame('2026-12-14 14:00', $this->utc($updated['sla_paused_at']));
        $this->assertSame('paused', $updated['sla_state']);
        $this->assertSame('2026-12-14 20:00', $this->utc($updated['sla_resolution_due_at']));
    }

    public function testUpdatesThatDoNotChangeThePriorityKeepTheDeadlinesHappyPath(): void
    {
        $this->policy(['is_default' => true]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->moveClockTo('2026-12-14 15:00');
        $this->policy(['priority' => TicketPriority::MEDIUM, 'resolution_minutes' => 60, 'first_response_minutes' => 30]);
        $updated = $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['title' => 'Renamed', 'priority' => 'medium'])
            ->assertOk()->json('data');

        $this->assertSame($ticket['sla_policy_id'], $updated['sla_policy_id']);
        $this->assertSame($ticket['sla_resolution_due_at'], $updated['sla_resolution_due_at']);
    }

    public function testPriorityChangeOfAResolvedTicketKeepsItsDeadlinesSadPath(): void
    {
        $this->policy(['is_default' => true]);
        $this->policy(['priority' => TicketPriority::CRITICAL, 'first_response_minutes' => 10, 'resolution_minutes' => 20]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);
        $this->changeStatus($ticket['id'], $token, 'resolved');

        $updated = $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['priority' => 'critical'])->assertOk()->json('data');

        $this->assertSame($ticket['sla_policy_id'], $updated['sla_policy_id']);
        $this->assertSame($ticket['sla_resolution_due_at'], $updated['sla_resolution_due_at']);
    }

    public function testPriorityChangeWithoutAnyPolicyKeepsTheCurrentOneSadPath(): void
    {
        $policy = $this->policy(['is_default' => true]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        // The only policy is deactivated afterwards (directly): no policy is usable for the new priority.
        $this->tenant->run(static fn () => SlaPolicy::query()->whereKey($policy->id)->update(['is_active' => false]));

        $updated = $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['priority' => 'high'])->assertOk()->json('data');

        $this->assertSame($policy->id, $updated['sla_policy_id']);
        $this->assertSame($ticket['sla_resolution_due_at'], $updated['sla_resolution_due_at']);
    }

    // ---------------------------------------------------------------- state

    /**
     * Builds a ticket framed in a 240/600 policy at Monday 09:00 local (12:00 UTC) and evaluates its state
     * at the given instant.
     *
     * @param array<string, mixed> $attributes extra ticket attributes applied before the evaluation
     *
     * @return array{SlaState, int|null, int|null}
     */
    private function stateAt(string $utcMoment, array $attributes = []): array
    {
        $this->moveClockTo('2026-12-14 12:00');
        $policy = $this->policy(['first_response_minutes' => 240, 'resolution_minutes' => 600]);

        $ticket = $this->tenant->run(function () use ($policy, $attributes): Ticket {
            $ticket = Ticket::factory()->create(['sla_policy_id' => $policy->id]);
            SlaEnrollmentService::enroll($ticket);
            $ticket->forceFill($attributes)->save();

            return $ticket;
        });

        $this->moveClockTo($utcMoment);

        return $this->tenant->run(static function () use ($ticket): array {
            $snapshot = SlaStateService::evaluate(
                Ticket::query()->with('slaPolicy')->findOrFail($ticket->id),
                SlaSettingsService::businessHours(),
                now()->utc(),
            );

            return [$snapshot->state, $snapshot->firstResponseRemainingMinutes, $snapshot->resolutionRemainingMinutes];
        });
    }

    public function testStateIsOkWhenFarFromTheDeadlinesHappyPath(): void
    {
        [$state, $first, $resolution] = $this->stateAt('2026-12-14 12:30');

        $this->assertSame(SlaState::OK, $state);
        $this->assertSame(210, $first);
        $this->assertSame(570, $resolution);
    }

    public function testWarningAtExactlyTheThresholdHappyPath(): void
    {
        $answered = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 12:10', 'UTC')];

        // The deadline is Tuesday 09:00 local; at Tuesday 08:00 local (11:00 UTC) 60 minutes remain.
        [$state, , $remaining] = $this->stateAt('2026-12-15 11:00', $answered);
        $this->assertSame(60, $remaining);
        $this->assertSame(SlaState::WARNING, $state);
    }

    public function testWarningBoundaryIsInclusiveAt120RemainingMinutesHappyPath(): void
    {
        $answered = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 12:10', 'UTC')];

        // Monday 17:00 local: 60 minutes left today + 60 tomorrow before the Tuesday 09:00 deadline = 120 remaining.
        [$state, , $remaining] = $this->stateAt('2026-12-14 20:00', $answered);
        $this->assertSame(120, $remaining);
        $this->assertSame(SlaState::WARNING, $state);
    }

    public function testJustAboveTheThresholdIsStillOkSadPath(): void
    {
        $answered = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 12:10', 'UTC')];

        // Monday 16:59 local: 61 minutes left today + 60 tomorrow = 121 remaining.
        [$state, , $remaining] = $this->stateAt('2026-12-14 19:59', $answered);
        $this->assertSame(121, $remaining);
        $this->assertSame(SlaState::OK, $state);
    }

    public function testCustomThresholdMovesTheWarningPointHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->api('PUT', 'sla/business-hours', $token, [
            'timezone' => 'America/Sao_Paulo',
            'working_days' => [1, 2, 3, 4, 5],
            'start_time' => '08:00',
            'end_time' => '18:00',
            'warning_threshold_percent' => 50,
        ])->assertOk();
        $answered = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 12:10', 'UTC')];

        // 50% of 600 minutes = 300. Monday 13:59 local leaves 301 (ok); 14:00 local leaves exactly 300 (warning).
        [$before, , $remainingBefore] = $this->stateAt('2026-12-14 16:59', $answered);
        $this->assertSame(301, $remainingBefore);
        $this->assertSame(SlaState::OK, $before);

        [$state, , $remaining] = $this->stateAt('2026-12-14 17:00', $answered);
        $this->assertSame(300, $remaining);
        $this->assertSame(SlaState::WARNING, $state);
    }

    public function testStateIsBreachedWhenTheFirstResponseIsOverdueSadPath(): void
    {
        // Monday 13:30 local (16:30 UTC): the first response was due at 13:00 local.
        [$state, $first, $resolution] = $this->stateAt('2026-12-14 16:30');

        $this->assertSame(SlaState::BREACHED, $state);
        $this->assertSame(-30, $first);
        $this->assertSame(600 - 270, $resolution);
    }

    public function testStateIsBreachedWhenTheResolutionIsOverdueSadPath(): void
    {
        $answered = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 12:10', 'UTC')];

        // Tuesday 09:30 local: the resolution was due at 09:00 local.
        [$state, $first, $resolution] = $this->stateAt('2026-12-15 12:30', $answered);

        $this->assertSame(SlaState::BREACHED, $state);
        $this->assertNull($first);
        $this->assertSame(-30, $resolution);
    }

    public function testAnsweredOnTimeIsNotABreachOfTheFirstResponseHappyPath(): void
    {
        $answered = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 15:59', 'UTC')];

        [$state, $first] = $this->stateAt('2026-12-14 19:00', $answered);

        $this->assertSame(SlaState::OK, $state);
        $this->assertNull($first);
    }

    public function testAnsweredLateIsStillABreachSadPath(): void
    {
        $answered = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 16:01', 'UTC')];

        [$state] = $this->stateAt('2026-12-14 17:00', $answered);

        $this->assertSame(SlaState::BREACHED, $state);
    }

    public function testResolvedOnTimeIsOkAndResolvedLateIsBreachedHappyAndSadPath(): void
    {
        $base = ['first_responded_at' => CarbonImmutable::parse('2026-12-14 12:10', 'UTC'), 'status' => TicketStatus::RESOLVED];

        [$onTime, , $remainingOnTime] = $this->stateAt('2026-12-16 12:00', $base + ['resolved_at' => CarbonImmutable::parse('2026-12-15 11:59', 'UTC')]);
        $this->assertSame(SlaState::OK, $onTime);
        $this->assertNull($remainingOnTime);

        [$late] = $this->stateAt('2026-12-16 12:00', $base + ['resolved_at' => CarbonImmutable::parse('2026-12-15 12:01', 'UTC')]);
        $this->assertSame(SlaState::BREACHED, $late);
    }

    public function testTicketWithoutDeadlinesHasNoStateSadPath(): void
    {
        $state = $this->tenant->run(static function (): SlaState {
            $ticket = Ticket::factory()->create();

            return SlaStateService::evaluate($ticket, SlaSettingsService::businessHours(), now()->utc())->state;
        });

        $this->assertSame(SlaState::NONE, $state);
    }

    public function testListEndpointExposesTheSlaStateOfEachTicketHappyPath(): void
    {
        $policy = $this->policy(['is_default' => true, 'first_response_minutes' => 240, 'resolution_minutes' => 600]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->openTicket([], $token);

        // Monday 11:00 local: first response in 120 minutes, resolution in 420 today + 60 tomorrow.
        $this->moveClockTo('2026-12-14 14:00');
        $list = $this->api('GET', 'tickets', $token)->assertOk();

        $this->assertSame($policy->id, $list->json('data.0.sla_policy_id'));
        $this->assertSame('ok', $list->json('data.0.sla_state'));
        $this->assertSame(120, $list->json('data.0.sla_first_response_remaining_minutes'));
        $this->assertSame(480, $list->json('data.0.sla_remaining_minutes'));
    }

    // ---------------------------------------------------------------- breach command

    /**
     * @return list<TicketTimeline>
     */
    private function breachEntries(int $ticketId, ?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): array => TicketTimeline::query()
            ->where('ticket_id', $ticketId)
            ->where('type', TimelineEntryType::SLA_BREACH->value)
            ->orderBy('id')
            ->get()
            ->all());
    }

    private function openFramedTicket(?Tenant $tenant = null): int
    {
        $tenant ??= $this->tenant;

        $ticket = $tenant->run(function (): Ticket {
            $ticket = Ticket::factory()->create();
            $policy = SlaPolicy::factory()->create(['first_response_minutes' => 240, 'resolution_minutes' => 600]);
            $ticket->forceFill(['sla_policy_id' => $policy->id])->save();
            SlaEnrollmentService::enroll($ticket);

            return $ticket;
        });

        return $ticket->id;
    }

    public function testBreachCommandLogsEachBreachExactlyOnceHappyPath(): void
    {
        $ticketId = $this->openFramedTicket();

        // Before any deadline: nothing is logged.
        $this->moveClockTo('2026-12-14 15:00');
        Artisan::call('sla:check-breaches');
        $this->assertSame([], $this->breachEntries($ticketId));

        // First response deadline passed (Monday 13:00 local).
        $this->moveClockTo('2026-12-14 16:05');
        $this->artisan('sla:check-breaches')->expectsOutputToContain('SLA breaches logged: 1')->assertExitCode(0);
        $entries = $this->breachEntries($ticketId);
        $this->assertCount(1, $entries);
        $this->assertSame('first_response', $entries[0]->metadata['kind']);
        $this->assertSame('2026-12-14T16:00:00+00:00', $entries[0]->metadata['due_at']);
        $this->assertTrue($entries[0]->is_internal);
        $this->assertNull($entries[0]->author_id);

        // Rerunning (even much later) never repeats the same breach.
        $this->artisan('sla:check-breaches')->expectsOutputToContain('SLA breaches logged: 0')->assertExitCode(0);
        $this->assertCount(1, $this->breachEntries($ticketId));

        // The resolution deadline (Tuesday 09:00 local) is a different breach.
        $this->moveClockTo('2026-12-15 12:05');
        $this->artisan('sla:check-breaches')->expectsOutputToContain('SLA breaches logged: 1')->assertExitCode(0);
        $this->artisan('sla:check-breaches')->assertExitCode(0);

        $kinds = array_map(static fn (TicketTimeline $entry): string => $entry->metadata['kind'], $this->breachEntries($ticketId));
        $this->assertSame(['first_response', 'resolution'], $kinds);
    }

    public function testBreachCommandSkipsPausedAnsweredAndFinishedTicketsSadPath(): void
    {
        $paused = $this->openFramedTicket();
        $answered = $this->openFramedTicket();
        $resolved = $this->openFramedTicket();
        $closed = $this->openFramedTicket();

        $this->tenant->run(static function () use ($paused, $answered, $resolved, $closed): void {
            Ticket::query()->whereKey($paused)->update([
                'sla_paused_at' => CarbonImmutable::parse('2026-12-14 13:00', 'UTC'),
                'status' => TicketStatus::WAITING_CLIENT->value,
            ]);
            Ticket::query()->whereKey($answered)->update(['first_responded_at' => CarbonImmutable::parse('2026-12-14 13:00', 'UTC')]);
            Ticket::query()->whereKey($resolved)->update([
                'status' => TicketStatus::RESOLVED->value,
                'resolved_at' => CarbonImmutable::parse('2026-12-14 15:00', 'UTC'),
            ]);
            Ticket::query()->whereKey($closed)->update(['status' => TicketStatus::CLOSED->value]);
        });

        // After the first response deadline only: the answered ticket has nothing to breach yet.
        $this->moveClockTo('2026-12-14 17:00');
        $this->artisan('sla:check-breaches')->expectsOutputToContain('SLA breaches logged: 0')->assertExitCode(0);

        // After the resolution deadline: only the answered (but unresolved) ticket breaches.
        $this->moveClockTo('2026-12-15 13:00');
        $this->artisan('sla:check-breaches')->expectsOutputToContain('SLA breaches logged: 1')->assertExitCode(0);

        $this->assertCount(0, $this->breachEntries($paused));
        $this->assertCount(1, $this->breachEntries($answered));
        $this->assertCount(0, $this->breachEntries($resolved));
        $this->assertCount(0, $this->breachEntries($closed));
    }

    public function testBreachCommandRearmsAfterTheDeadlineWasExtendedHappyPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 60, 'resolution_minutes' => 120]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);
        $this->api('POST', 'tickets/' . $ticket['id'] . '/replies', $token, ['content' => 'Hello'])->assertCreated();

        // Resolution due Monday 11:00 local; breached at 12:00 local.
        $this->moveClockTo('2026-12-14 15:00');
        Artisan::call('sla:check-breaches');
        $this->assertCount(1, $this->breachEntries($ticket['id']));

        // A longer policy of the new priority pushes the deadline into the future: the old breach is released.
        $this->tenant->run(static fn () => SlaPolicy::factory()->create([
            'priority' => TicketPriority::HIGH,
            'first_response_minutes' => 60,
            'resolution_minutes' => 1200,
        ]));
        $this->api('PUT', 'tickets/' . $ticket['id'], $token, ['priority' => 'high'])->assertOk();
        Artisan::call('sla:check-breaches');
        $this->assertCount(1, $this->breachEntries($ticket['id']), 'No breach while the new deadline is in the future.');

        // Breaching the new deadline is a new, separately logged breach.
        $this->moveClockTo('2026-12-16 20:00');
        Artisan::call('sla:check-breaches');
        Artisan::call('sla:check-breaches');
        $this->assertCount(2, $this->breachEntries($ticket['id']));
    }

    public function testBreachCommandProcessesEveryTenantAndOptionallyOneSadAndHappyPath(): void
    {
        $other = $this->createTenant();
        $mine = $this->openFramedTicket();
        $theirs = $this->openFramedTicket($other);

        $this->moveClockTo('2026-12-14 16:30');
        $this->artisan('sla:check-breaches', ['--tenant' => $other->getTenantKey()])
            ->expectsOutputToContain('SLA breaches logged: 1')
            ->assertExitCode(0);
        $this->assertCount(0, $this->breachEntries($mine));
        $this->assertCount(1, $this->breachEntries($theirs, $other));

        $this->artisan('sla:check-breaches')->expectsOutputToContain('SLA breaches logged: 1')->assertExitCode(0);
        $this->assertCount(1, $this->breachEntries($mine));
        $this->assertCount(1, $this->breachEntries($theirs, $other));
    }

    public function testBreachCommandSkipsSuspendedAndCanceledTenantsSadPath(): void
    {
        $suspended = $this->createTenant(['status' => TenantStatus::SUSPENDED]);
        $canceled = $this->createTenant(['status' => TenantStatus::CANCELED]);
        $suspendedTicket = $this->openFramedTicket($suspended);
        $canceledTicket = $this->openFramedTicket($canceled);

        $this->moveClockTo('2026-12-15 13:00');
        $this->artisan('sla:check-breaches')->expectsOutputToContain('SLA breaches logged: 0')->assertExitCode(0);

        $this->assertCount(0, $this->breachEntries($suspendedTicket, $suspended));
        $this->assertCount(0, $this->breachEntries($canceledTicket, $canceled));
    }

    public function testBreachCommandKeepsGoingWhenOneTenantFailsSadPath(): void
    {
        $ticketId = $this->openFramedTicket();

        // The timeline of this tenant is unavailable, so logging its breach fails (and rolls the claim back).
        $broken = $this->createTenant();
        $brokenTicket = $this->openFramedTicket($broken);
        $broken->run(static function (): void {
            DB::statement('ALTER TABLE ticket_timelines RENAME TO ticket_timelines_unavailable');
        });

        $this->moveClockTo('2026-12-14 16:30');
        $this->artisan('sla:check-breaches')
            ->expectsOutputToContain('Tenants that failed: 1')
            ->assertExitCode(1);

        $this->assertCount(1, $this->breachEntries($ticketId));
        $this->assertNull($broken->run(static fn () => Ticket::query()->findOrFail($brokenTicket)->sla_first_response_breached_at));
    }

    public function testBreachCommandReportsAnUnknownTenantSadPath(): void
    {
        $this->artisan('sla:check-breaches', ['--tenant' => 'does-not-exist'])
            ->expectsOutputToContain('SLA breaches logged: 0')
            ->assertExitCode(0);
    }

    public function testBreachEntriesAreInternalAndHiddenFromClientsSadPath(): void
    {
        $this->policy(['is_default' => true, 'first_response_minutes' => 60, 'resolution_minutes' => 120]);
        $token = $this->tokenFor(UserRole::ADMIN);
        $ticket = $this->openTicket([], $token);

        $this->moveClockTo('2026-12-14 16:00');
        Artisan::call('sla:check-breaches');

        $timeline = $this->api('GET', 'tickets/' . $ticket['id'] . '/timeline?type=sla_breach', $token)->assertOk();
        $this->assertSame(2, $timeline->json('meta.total'));
        $this->assertSame([true, true], $timeline->json('data.*.is_internal'));

        $requesterId = $this->tenant->run(static function () use ($ticket): int {
            $client = \App\Models\User::factory()->create(['customer_id' => Ticket::query()->findOrFail($ticket['id'])->customer_id]);
            $client->assignRole(UserRole::CLIENT->value);
            Ticket::query()->whereKey($ticket['id'])->update(['requester_id' => $client->id]);

            return $client->id;
        });
        $client = $this->tenant->run(static fn () => \App\Models\User::query()->findOrFail($requesterId));

        $clientView = $this->api('GET', 'tickets/' . $ticket['id'] . '/timeline', $this->tokenOf($client))->assertOk();
        $this->assertSame(0, $clientView->json('meta.total'));
    }

    public function testBreachCommandIsScheduledEveryFiveMinutesHappyPath(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'sla:check-breaches'));

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
    }
}
