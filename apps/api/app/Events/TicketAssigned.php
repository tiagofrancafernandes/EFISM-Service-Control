<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\User;

/**
 * Dispatched after the assignee of a ticket changed (assigned, reassigned or unassigned).
 */
final class TicketAssigned
{
    public function __construct(
        public readonly Ticket $ticket,
        public readonly ?int $previousAssigneeId,
        public readonly ?User $actor,
    ) {
    }
}
