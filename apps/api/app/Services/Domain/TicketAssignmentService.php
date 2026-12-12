<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\TenantPermission;
use App\Events\TicketAssigned;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\ValidationException;

if (!class_exists(TicketAssignmentService::class)) {
    /**
     * Assigns tickets to staff members respecting the department of the ticket.
     */
    final class TicketAssignmentService
    {
        /**
         * @throws ValidationException
         */
        public static function assign(Ticket $ticket, ?User $assignee, ?User $actor = null): Ticket
        {
            if ($ticket->status->isFinal()) {
                throw ValidationException::withMessages([
                    'ticket' => ['A closed ticket cannot be reassigned.'],
                ]);
            }

            if ($assignee !== null) {
                static::guardAssignable($ticket, $assignee);
            }

            $previousAssigneeId = $ticket->assignee_id;
            $newAssigneeId = $assignee?->getKey();

            if ($previousAssigneeId === $newAssigneeId) {
                return $ticket;
            }

            $ticket->assignee_id = $newAssigneeId;
            $ticket->save();

            event(new TicketAssigned($ticket, $previousAssigneeId, $actor));

            return $ticket->refresh();
        }

        /**
         * Staff that can work on the ticket: able to update tickets and, when the ticket has a department,
         * either managing departments (admin) or a member of that department.
         */
        public static function canBeAssigned(Ticket $ticket, User $candidate): bool
        {
            if (!$candidate->checkPermissionTo(TenantPermission::TICKETS_UPDATE->value)) {
                return false;
            }

            if ($ticket->department_id === null) {
                return true;
            }

            if ($candidate->checkPermissionTo(TenantPermission::DEPARTMENTS_MANAGE->value)) {
                return true;
            }

            return $candidate->belongsToDepartment((int) $ticket->department_id);
        }

        /**
         * @throws ValidationException
         */
        private static function guardAssignable(Ticket $ticket, User $assignee): void
        {
            if (static::canBeAssigned($ticket, $assignee)) {
                return;
            }

            throw ValidationException::withMessages([
                'assignee_id' => ['The user cannot work on tickets of this department.'],
            ]);
        }
    }
}
