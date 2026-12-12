<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\User;

/**
 * Dispatched after a ticket is opened. Consumed by the timeline (004-02) and SLA engine (005-01).
 */
final class TicketOpened
{
    public function __construct(
        public readonly Ticket $ticket,
        public readonly ?User $actor,
    ) {
    }
}
