<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Models\SlaPolicy;
use App\Models\Ticket;
use Carbon\CarbonInterface;

if (!class_exists(SlaEnrollmentService::class)) {
    /**
     * Frames a ticket in an SLA policy, writes its deadlines and runs the pause/resume of the clock.
     *
     * Deadlines are `created_at` plus the policy minutes plus the business minutes the clock stayed paused.
     * A tenant without a usable policy leaves the ticket without SLA (state `none`), it never blocks the ticket.
     */
    final class SlaEnrollmentService
    {
        /**
         * Frames a freshly opened ticket in the chosen policy (`sla_policy_id`) or, failing that, in the
         * policy of its priority / the tenant default.
         */
        public static function enroll(Ticket $ticket): void
        {
            $policy = SlaPolicyService::resolveFor($ticket->priority, $ticket->sla_policy_id);

            if ($policy === null) {
                return;
            }

            static::apply($ticket, $policy);
        }

        /**
         * Priority changed: the ticket moves to the policy of the new priority (else the default) and the deadlines
         * are recomputed from the opening date, keeping the time already spent paused. Finished tickets keep theirs.
         */
        public static function reevaluate(Ticket $ticket): void
        {
            if (static::isFinished($ticket)) {
                return;
            }

            $policy = SlaPolicyService::resolveFor($ticket->priority);

            if ($policy === null) {
                return;
            }

            static::apply($ticket, $policy);
        }

        /**
         * Stops the clock (waiting_client / waiting_part).
         */
        public static function pause(Ticket $ticket, CarbonInterface $at): void
        {
            if (!static::hasDeadlines($ticket)) {
                return;
            }

            if ($ticket->sla_paused_at !== null) {
                return;
            }

            $ticket->sla_paused_at = $at->copy()->utc();
            $ticket->save();
        }

        /**
         * Restarts the clock: the business minutes spent paused push the pending deadlines forward.
         */
        public static function resume(Ticket $ticket, CarbonInterface $at): void
        {
            if ($ticket->sla_paused_at === null) {
                return;
            }

            $hours = SlaSettingsService::businessHours();
            $pausedMinutes = SlaCalculatorService::businessMinutesBetween($ticket->sla_paused_at, $at, $hours);

            $ticket->sla_paused_minutes = (int) $ticket->sla_paused_minutes + $pausedMinutes;
            $ticket->sla_paused_at = null;

            if ($ticket->sla_resolution_due_at !== null) {
                $ticket->sla_resolution_due_at = SlaCalculatorService::addBusinessMinutes($ticket->sla_resolution_due_at, $pausedMinutes, $hours);
            }

            if ($ticket->sla_first_response_due_at !== null && $ticket->first_responded_at === null) {
                $ticket->sla_first_response_due_at = SlaCalculatorService::addBusinessMinutes($ticket->sla_first_response_due_at, $pausedMinutes, $hours);
            }

            static::releaseBreachFlags($ticket, $at);
            $ticket->save();
        }

        private static function apply(Ticket $ticket, SlaPolicy $policy): void
        {
            $hours = SlaSettingsService::businessHours();
            $extraMinutes = (int) $ticket->sla_paused_minutes;

            $ticket->sla_policy_id = $policy->getKey();
            $ticket->sla_resolution_due_at = SlaCalculatorService::addBusinessMinutes(
                $ticket->created_at,
                $policy->resolution_minutes + $extraMinutes,
                $hours,
            );

            // An answered ticket keeps the first response deadline it was judged against.
            if ($ticket->first_responded_at === null || $ticket->sla_first_response_due_at === null) {
                $ticket->sla_first_response_due_at = SlaCalculatorService::addBusinessMinutes(
                    $ticket->created_at,
                    $policy->first_response_minutes + $extraMinutes,
                    $hours,
                );
            }

            static::releaseBreachFlags($ticket, now()->utc());
            $ticket->save();
        }

        /**
         * A deadline pushed into the future makes a previously logged breach obsolete, so a new breach can be logged.
         */
        private static function releaseBreachFlags(Ticket $ticket, CarbonInterface $now): void
        {
            if ($ticket->sla_first_response_due_at !== null && $ticket->sla_first_response_due_at->greaterThan($now)) {
                $ticket->sla_first_response_breached_at = null;
            }

            if ($ticket->sla_resolution_due_at !== null && $ticket->sla_resolution_due_at->greaterThan($now)) {
                $ticket->sla_resolution_breached_at = null;
            }
        }

        private static function hasDeadlines(Ticket $ticket): bool
        {
            return $ticket->sla_first_response_due_at !== null || $ticket->sla_resolution_due_at !== null;
        }

        private static function isFinished(Ticket $ticket): bool
        {
            return $ticket->status->isFinal() || $ticket->resolved_at !== null;
        }
    }
}
