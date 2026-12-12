<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Models\Ticket;

if (!class_exists(TicketLookupService::class)) {
    /**
     * Public (unauthenticated) ticket lookup: the protocol alone is never enough, the requester must also
     * prove knowledge of the secret token returned at opening or of the e-mail registered on the ticket.
     */
    final class TicketLookupService
    {
        public static function find(string $protocol, ?string $email, ?string $token): ?Ticket
        {
            $ticket = Ticket::query()
                ->with(['category', 'requester', 'customer'])
                ->where('protocol', TicketProtocolService::normalize($protocol))
                ->first();

            if ($ticket === null) {
                return null;
            }

            if (static::tokenMatches($ticket, $token)) {
                return $ticket;
            }

            if (static::emailMatches($ticket, $email)) {
                return $ticket;
            }

            return null;
        }

        private static function tokenMatches(Ticket $ticket, ?string $token): bool
        {
            if ($token === null || $token === '') {
                return false;
            }

            $expected = (string) $ticket->getAttributeValue('public_token');

            return hash_equals($expected, $token);
        }

        private static function emailMatches(Ticket $ticket, ?string $email): bool
        {
            $email = mb_strtolower(trim((string) $email));

            if ($email === '') {
                return false;
            }

            $registered = [
                mb_strtolower((string) $ticket->requester?->email),
                mb_strtolower((string) $ticket->customer?->email),
            ];

            return in_array($email, array_filter($registered), true);
        }
    }
}
