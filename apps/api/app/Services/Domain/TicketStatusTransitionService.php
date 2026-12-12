<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\TicketStatus;
use App\Events\TicketStatusChanged;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

if (!class_exists(TicketStatusTransitionService::class)) {
    /**
     * State machine of the ticket status (the allowed transitions live in {@see TicketStatus}).
     */
    final class TicketStatusTransitionService
    {
        /**
         * @throws ValidationException
         */
        public static function transition(Ticket $ticket, TicketStatus $target, ?User $actor = null): Ticket
        {
            $from = $ticket->status;

            static::guard($from, $target);

            DB::transaction(static function () use ($ticket, $target): void {
                static::applyTimestamps($ticket, $target);

                $ticket->status = $target;
                $ticket->save();
            });

            event(new TicketStatusChanged($ticket, $from, $target, $actor));

            return $ticket->refresh();
        }

        /**
         * @throws ValidationException
         */
        public static function guard(TicketStatus $from, TicketStatus $target): void
        {
            if ($from === $target) {
                throw ValidationException::withMessages([
                    'status' => ['The ticket is already ' . $target->value . '.'],
                ]);
            }

            if (!$from->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => ['A ticket cannot move from ' . $from->value . ' to ' . $target->value . '.'],
                ]);
            }
        }

        private static function applyTimestamps(Ticket $ticket, TicketStatus $target): void
        {
            $now = now()->utc();

            if ($target === TicketStatus::RESOLVED) {
                $ticket->resolved_at = $now;
            }

            if ($target === TicketStatus::IN_PROGRESS) {
                // Reopening a resolved ticket clears the resolution date.
                $ticket->resolved_at = null;
            }

            if ($target === TicketStatus::CLOSED) {
                $ticket->closed_at = $now;
            }
        }
    }
}
