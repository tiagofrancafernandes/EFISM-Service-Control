<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketAssigned;
use App\Services\Domain\TicketTimelineService;

/**
 * Writes assignments, reassignments and unassignments (also the one made when the ticket is opened).
 */
final class RecordTicketAssignmentInTimeline
{
    public function handle(TicketAssigned $event): void
    {
        TicketTimelineService::recordAssignment($event->ticket, $event->previousAssigneeId, $event->actor);
    }
}
