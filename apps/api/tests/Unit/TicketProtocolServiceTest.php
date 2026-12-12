<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Customer;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Services\Domain\TicketProtocolService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\TestCase;

class TicketProtocolServiceTest extends TestCase
{
    use InteractsWithTenantSchemas;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    public function testProtocolsAreSequentialAndPaddedHappyPath(): void
    {
        $year = now()->utc()->format('Y');

        $protocols = $this->tenant->run(static fn (): array => [
            TicketProtocolService::nextProtocol(),
            TicketProtocolService::nextProtocol(),
            TicketProtocolService::nextProtocol(),
        ]);

        $this->assertSame([$year . '-000001', $year . '-000002', $year . '-000003'], $protocols);
    }

    public function testCodesAreSequentialAndIndependentFromProtocolsHappyPath(): void
    {
        $codes = $this->tenant->run(static function (): array {
            TicketProtocolService::nextProtocol();

            return [TicketProtocolService::nextCode(), TicketProtocolService::nextCode()];
        });

        $this->assertSame(['TKT-0001', 'TKT-0002'], $codes);
    }

    public function testProtocolCounterRestartsEveryYearHappyPath(): void
    {
        $protocols = $this->tenant->run(static fn (): array => [
            TicketProtocolService::nextProtocol(CarbonImmutable::parse('2026-12-31 23:59:00')),
            TicketProtocolService::nextProtocol(CarbonImmutable::parse('2027-01-01 00:01:00')),
            TicketProtocolService::nextProtocol(CarbonImmutable::parse('2026-12-31 23:59:30')),
        ]);

        $this->assertSame(['2026-000001', '2027-000001', '2026-000002'], $protocols);
    }

    public function testCodeGrowsBeyondPaddingWithoutCollisionsHappyPath(): void
    {
        $this->tenant->run(static function (): void {
            DB::table('ticket_sequences')->insert([
                'scope' => 'code',
                'last_number' => 9999,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertSame('TKT-10000', $this->tenant->run(static fn (): string => TicketProtocolService::nextCode()));
    }

    public function testManyNumbersAreUniqueAndGapFreeHappyPath(): void
    {
        $numbers = $this->tenant->run(static function (): array {
            $generated = [];

            for ($index = 0; $index < 50; $index++) {
                $generated[] = (int) substr(TicketProtocolService::nextProtocol(), -6);
            }

            return $generated;
        });

        $this->assertSame(range(1, 50), $numbers);
    }

    public function testRolledBackOpeningGivesItsNumberBackWithoutGapSadPath(): void
    {
        $protocols = $this->tenant->run(function (): array {
            $first = TicketProtocolService::nextProtocol();

            try {
                DB::transaction(static function (): void {
                    TicketProtocolService::nextProtocol();

                    throw new RuntimeException('ticket insert failed');
                });
            } catch (RuntimeException) {
                // Expected: the transaction (and the reserved number) is rolled back.
            }

            return [$first, TicketProtocolService::nextProtocol()];
        });

        $year = now()->utc()->format('Y');

        $this->assertSame([$year . '-000001', $year . '-000002'], $protocols);
    }

    public function testTenantsHaveIndependentCountersHappyPath(): void
    {
        $other = $this->createTenant();

        $this->tenant->run(static fn (): string => TicketProtocolService::nextProtocol());
        $this->tenant->run(static fn (): string => TicketProtocolService::nextProtocol());

        $this->assertSame(
            now()->utc()->format('Y') . '-000001',
            $other->run(static fn (): string => TicketProtocolService::nextProtocol()),
        );
        $this->assertSame('TKT-0001', $other->run(static fn (): string => TicketProtocolService::nextCode()));
    }

    public function testSameProtocolCannotBeStoredTwiceInATenantButCanInAnotherSadPath(): void
    {
        $other = $this->createTenant();

        $this->tenant->run(static function (): void {
            Ticket::factory()->create(['protocol' => '2026-000001']);
        });

        $other->run(static function (): void {
            Ticket::factory()->create(['protocol' => '2026-000001']);
        });

        $this->expectException(QueryException::class);

        $this->tenant->run(static function (): void {
            Ticket::factory()->create(['protocol' => '2026-000001']);
        });
    }

    public function testConcurrentOpeningsAreSerializedByTheCounterRowLockHappyPath(): void
    {
        $this->tenant->run(function (): void {
            $searchPath = (string) DB::selectOne('SHOW search_path')->search_path;

            DB::connectUsing('concurrent', (array) config('database.connections.' . config('database.default')), true);
            DB::connection('concurrent')->statement('SET search_path TO ' . $searchPath);

            DB::beginTransaction();
            $first = TicketProtocolService::nextProtocol();

            // A second session cannot take the next number while the first transaction holds the counter row.
            $blocked = false;
            DB::connection('concurrent')->beginTransaction();
            DB::connection('concurrent')->statement("SET LOCAL lock_timeout = '300ms'");

            try {
                DB::connection('concurrent')->selectOne(
                    'INSERT INTO ticket_sequences (scope, last_number, created_at, updated_at) VALUES (?, 1, now(), now()) '
                    . 'ON CONFLICT (scope) DO UPDATE SET last_number = ticket_sequences.last_number + 1 RETURNING last_number',
                    ['protocol:' . now()->utc()->format('Y')],
                );
            } catch (QueryException) {
                $blocked = true;
            }

            DB::connection('concurrent')->rollBack();
            DB::commit();

            $second = TicketProtocolService::nextProtocol();

            DB::purge('concurrent');

            $this->assertTrue($blocked, 'The second session should wait for the counter row lock.');
            $this->assertNotSame($first, $second);
            $this->assertSame(now()->utc()->format('Y') . '-000002', $second);
        });
    }

    public function testNormalizeUppercasesAndTrims(): void
    {
        $this->assertSame('2026-000123', TicketProtocolService::normalize('  2026-000123 '));
        $this->assertSame('ABC', TicketProtocolService::normalize('abc'));
    }

    public function testCustomerFactoryIsAvailableForTicketsHappyPath(): void
    {
        $ticket = $this->tenant->run(static fn (): Ticket => Ticket::factory()->create());

        $this->assertNotNull($ticket->customer_id);
        $this->assertSame(1, $this->tenant->run(static fn (): int => Customer::query()->count()));
    }
}
