<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\DTOs\SlaBusinessHours;
use App\DTOs\SlaSnapshot;
use App\Enums\SlaState;
use App\Models\Ticket;
use Carbon\CarbonInterface;

if (!class_exists(SlaStateService::class)) {
    /**
     * Derives the SLA state of a ticket from its stored deadlines. Nothing is persisted here: the state is a
     * pure function of the ticket, the business hours and `$now`.
     */
    final class SlaStateService
    {
        public static function evaluate(Ticket $ticket, SlaBusinessHours $hours, CarbonInterface $now): SlaSnapshot
        {
            $firstDue = $ticket->sla_first_response_due_at;
            $resolutionDue = $ticket->sla_resolution_due_at;

            if ($firstDue === null && $resolutionDue === null) {
                return new SlaSnapshot(SlaState::NONE, null, null);
            }

            $isFinished = $ticket->status->isFinal() || $ticket->resolved_at !== null;
            $clock = static::clockOf($ticket, $isFinished, $now);
            $firstReference = $ticket->first_responded_at ?? $clock;

            $firstRemaining = null;
            $resolutionRemaining = null;

            if ($firstDue !== null && $ticket->first_responded_at === null && !$isFinished) {
                $firstRemaining = SlaCalculatorService::signedBusinessMinutesBetween($clock, $firstDue, $hours);
            }

            if ($resolutionDue !== null && !$isFinished) {
                $resolutionRemaining = SlaCalculatorService::signedBusinessMinutesBetween($clock, $resolutionDue, $hours);
            }

            $isBreached = ($resolutionDue !== null && $clock->greaterThan($resolutionDue))
                || ($firstDue !== null && $firstReference->greaterThan($firstDue));

            return new SlaSnapshot(
                static::stateOf($ticket, $hours, $isBreached, $isFinished, $firstRemaining, $resolutionRemaining),
                $firstRemaining,
                $resolutionRemaining,
            );
        }

        private static function stateOf(
            Ticket $ticket,
            SlaBusinessHours $hours,
            bool $isBreached,
            bool $isFinished,
            ?int $firstRemaining,
            ?int $resolutionRemaining,
        ): SlaState {
            if ($isBreached) {
                return SlaState::BREACHED;
            }

            if ($ticket->sla_paused_at !== null && !$isFinished) {
                return SlaState::PAUSED;
            }

            $isWarning = static::isRunningOut($firstRemaining, static::firstResponseTotal($ticket, $hours), $hours)
                || static::isRunningOut($resolutionRemaining, static::resolutionTotal($ticket, $hours), $hours);

            if ($isWarning) {
                return SlaState::WARNING;
            }

            return SlaState::OK;
        }

        /**
         * Warning starts when the remaining share of the window is at most (100 - threshold) percent.
         */
        private static function isRunningOut(?int $remaining, int $total, SlaBusinessHours $hours): bool
        {
            if ($remaining === null) {
                return false;
            }

            return $remaining * 100 <= $total * (100 - $hours->warningThresholdPercent);
        }

        private static function clockOf(Ticket $ticket, bool $isFinished, CarbonInterface $now): CarbonInterface
        {
            if ($isFinished) {
                return $ticket->resolved_at ?? $ticket->closed_at ?? $now;
            }

            return $ticket->sla_paused_at ?? $now;
        }

        private static function firstResponseTotal(Ticket $ticket, SlaBusinessHours $hours): int
        {
            $policy = $ticket->slaPolicy;

            if ($policy !== null) {
                return $policy->first_response_minutes;
            }

            return static::windowOf($ticket, $ticket->sla_first_response_due_at, $hours);
        }

        private static function resolutionTotal(Ticket $ticket, SlaBusinessHours $hours): int
        {
            $policy = $ticket->slaPolicy;

            if ($policy !== null) {
                return $policy->resolution_minutes;
            }

            return static::windowOf($ticket, $ticket->sla_resolution_due_at, $hours);
        }

        private static function windowOf(Ticket $ticket, ?CarbonInterface $due, SlaBusinessHours $hours): int
        {
            if ($due === null) {
                return 0;
            }

            return SlaCalculatorService::businessMinutesBetween($ticket->created_at, $due, $hours);
        }
    }
}
