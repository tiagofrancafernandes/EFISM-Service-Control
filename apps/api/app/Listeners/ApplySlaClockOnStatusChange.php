<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketStatusChanged;
use App\Services\Domain\SlaEnrollmentService;

/**
 * Entering a waiting status (waiting_client / waiting_part) pauses the SLA clock; leaving it resumes the clock.
 */
final class ApplySlaClockOnStatusChange
{
    public function handle(TicketStatusChanged $event): void
    {
        if ($event->to->isWaiting() && !$event->from->isWaiting()) {
            SlaEnrollmentService::pause($event->ticket, now()->utc());

            return;
        }

        if ($event->from->isWaiting() && !$event->to->isWaiting()) {
            SlaEnrollmentService::resume($event->ticket, now()->utc());
        }
    }
}
