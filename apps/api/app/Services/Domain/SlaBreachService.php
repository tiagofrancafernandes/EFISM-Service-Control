<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

if (!class_exists(SlaBreachService::class)) {
    /**
     * Writes SLA breaches of the current tenant into the ticket timeline, exactly once per breach.
     *
     * Each breach is claimed with a conditional UPDATE on the `sla_*_breached_at` column inside the same
     * transaction that writes the timeline entry, so reruns and concurrent runs never log it twice.
     */
    final class SlaBreachService
    {
        public const KIND_FIRST_RESPONSE = 'first_response';

        public const KIND_RESOLUTION = 'resolution';

        /**
         * @return array{first_response: int, resolution: int} Breaches newly logged by this run
         */
        public static function logBreaches(?CarbonInterface $now = null): array
        {
            $now = ($now ?? now())->copy()->utc();

            return [
                static::KIND_FIRST_RESPONSE => static::logKind(
                    static::KIND_FIRST_RESPONSE,
                    'sla_first_response_due_at',
                    'sla_first_response_breached_at',
                    $now,
                ),
                static::KIND_RESOLUTION => static::logKind(
                    static::KIND_RESOLUTION,
                    'sla_resolution_due_at',
                    'sla_resolution_breached_at',
                    $now,
                ),
            ];
        }

        private static function logKind(string $kind, string $dueColumn, string $breachedColumn, CarbonInterface $now): int
        {
            $logged = 0;

            static::candidates($kind, $dueColumn, $breachedColumn, $now)
                ->chunkById(100, static function ($tickets) use ($kind, $dueColumn, $breachedColumn, $now, &$logged): void {
                    foreach ($tickets as $ticket) {
                        $logged += static::claimAndLog($ticket, $kind, $dueColumn, $breachedColumn, $now);
                    }
                });

            return $logged;
        }

        /**
         * Running (not paused) tickets, still open for the target, past the deadline and not logged yet.
         *
         * @return Builder<Ticket>
         */
        private static function candidates(string $kind, string $dueColumn, string $breachedColumn, CarbonInterface $now): Builder
        {
            $query = Ticket::query()
                ->whereNull('sla_paused_at')
                ->whereNotIn('status', [TicketStatus::RESOLVED->value, TicketStatus::CLOSED->value])
                ->whereNotNull($dueColumn)
                ->where($dueColumn, '<', $now)
                ->whereNull($breachedColumn);

            if ($kind === static::KIND_FIRST_RESPONSE) {
                $query->whereNull('first_responded_at');
            }

            return $query;
        }

        private static function claimAndLog(Ticket $ticket, string $kind, string $dueColumn, string $breachedColumn, CarbonInterface $now): int
        {
            $dueAt = $ticket->{$dueColumn};

            return DB::transaction(static function () use ($ticket, $kind, $breachedColumn, $dueAt, $now): int {
                $claimed = Ticket::query()
                    ->whereKey($ticket->getKey())
                    ->whereNull($breachedColumn)
                    ->update([$breachedColumn => $now]);

                if ($claimed === 0) {
                    return 0;
                }

                TicketTimelineService::recordSlaBreach($ticket, $kind, $dueAt);

                return 1;
            });
        }
    }
}
