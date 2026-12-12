<?php

declare(strict_types=1);

namespace App\Services\Domain;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

if (!class_exists(TicketProtocolService::class)) {
    /**
     * Generates ticket protocols (`2026-000123`, restarting every year) and codes (`TKT-0001`).
     *
     * Counters live in the tenant schema (`ticket_sequences`). Each number is taken with a single atomic
     * `INSERT ... ON CONFLICT DO UPDATE` that locks the counter row until the surrounding transaction ends,
     * so concurrent openings are serialized and a rolled-back opening gives its number back (no gaps).
     * Call it inside the transaction that inserts the ticket.
     */
    final class TicketProtocolService
    {
        public const CODE_PREFIX = 'TKT';

        public const CODE_PADDING = 4;

        public const PROTOCOL_PADDING = 6;

        private const CODE_SCOPE = 'code';

        public static function nextProtocol(?CarbonInterface $moment = null): string
        {
            $year = ($moment ?? now()->utc())->format('Y');
            $number = static::nextNumber('protocol:' . $year);

            return $year . '-' . str_pad((string) $number, static::PROTOCOL_PADDING, '0', STR_PAD_LEFT);
        }

        public static function nextCode(): string
        {
            $number = static::nextNumber(static::CODE_SCOPE);

            return static::CODE_PREFIX . '-' . str_pad((string) $number, static::CODE_PADDING, '0', STR_PAD_LEFT);
        }

        /**
         * Protocols are typed by people: tolerate case and surrounding spaces.
         */
        public static function normalize(string $protocol): string
        {
            return strtoupper(trim($protocol));
        }

        /**
         * Next gap-free number of any counter scope (also used by the service order codes).
         */
        public static function nextNumber(string $scope): int
        {
            $now = now()->utc();

            $row = DB::selectOne(
                'INSERT INTO ticket_sequences (scope, last_number, created_at, updated_at) VALUES (?, 1, ?, ?) '
                . 'ON CONFLICT (scope) DO UPDATE SET last_number = ticket_sequences.last_number + 1, updated_at = EXCLUDED.updated_at '
                . 'RETURNING last_number',
                [$scope, $now, $now],
            );

            return (int) $row->last_number;
        }
    }
}
