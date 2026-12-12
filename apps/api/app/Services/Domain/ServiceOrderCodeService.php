<?php

declare(strict_types=1);

namespace App\Services\Domain;

if (!class_exists(ServiceOrderCodeService::class)) {
    /**
     * Generates the sequential service order codes (`OS-0001`), per tenant and without gaps.
     *
     * Shares the `ticket_sequences` counter table with the ticket protocols: the counter row is locked until
     * the surrounding transaction ends, so a rolled-back conversion gives its number back.
     * Call it inside the transaction that inserts the service order.
     */
    final class ServiceOrderCodeService
    {
        public const CODE_PREFIX = 'OS';

        public const CODE_PADDING = 4;

        private const SCOPE = 'service_order_code';

        public static function nextCode(): string
        {
            $number = TicketProtocolService::nextNumber(static::SCOPE);

            return static::CODE_PREFIX . '-' . str_pad((string) $number, static::CODE_PADDING, '0', STR_PAD_LEFT);
        }
    }
}
