<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/**
 * Dispatched after a valid status transition was persisted.
 */
final class TicketStatusChanged
{
    public function __construct(
        public readonly Ticket $ticket,
        public readonly TicketStatus $from,
        public readonly TicketStatus $to,
        public readonly ?User $actor,
    ) {
    }
}
