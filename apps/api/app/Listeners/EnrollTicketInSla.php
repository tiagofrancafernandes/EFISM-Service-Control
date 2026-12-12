<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketOpened;
use App\Services\Domain\SlaEnrollmentService;

/**
 * Frames a newly opened ticket in its SLA policy and calculates the deadlines.
 */
final class EnrollTicketInSla
{
    public function handle(TicketOpened $event): void
    {
        SlaEnrollmentService::enroll($event->ticket);
    }
}
