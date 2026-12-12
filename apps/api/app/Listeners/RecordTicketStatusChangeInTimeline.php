<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketStatusChanged;
use App\Services\Domain\TicketTimelineService;

/**
 * Writes the status transition into the ticket timeline.
 */
final class RecordTicketStatusChangeInTimeline
{
    public function handle(TicketStatusChanged $event): void
    {
        TicketTimelineService::recordStatusChange($event->ticket, $event->from, $event->to, $event->actor);
    }
}
