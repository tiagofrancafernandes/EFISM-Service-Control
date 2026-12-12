<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\DTOs\SlaBusinessHours;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use LogicException;

if (!class_exists(SlaCalculatorService::class)) {
    /**
     * Pure business-hour arithmetic. Instants are stored in UTC; the working window is evaluated in the tenant
     * timezone, so the same instant always yields the same result for the same business hours.
     *
     * A moment exactly at the end of the window counts as outside it; a deadline that lands exactly on the end
     * of the window stays there (it does not roll over to the next day).
     */
    final class SlaCalculatorService
    {
        /**
         * Safety net against endless loops (about 27 years of days).
         */
        private const MAX_ITERATIONS = 10000;

        /**
         * Moment (UTC) reached after spending the given business minutes starting at `$from`.
         */
        public static function addBusinessMinutes(CarbonInterface $from, int $minutes, SlaBusinessHours $hours): CarbonImmutable
        {
            $remainingSeconds = max($minutes, 0) * 60;
            $cursor = static::alignToWorkingTime(static::toTenantTime($from, $hours), $hours);

            for ($iteration = 0; $iteration < static::MAX_ITERATIONS; $iteration++) {
                $windowEnd = $hours->windowEnd($cursor);
                $availableSeconds = $windowEnd->getTimestamp() - $cursor->getTimestamp();

                if ($remainingSeconds <= $availableSeconds) {
                    return $cursor->addSeconds($remainingSeconds)->utc();
                }

                $remainingSeconds -= $availableSeconds;
                $cursor = static::alignToWorkingTime($windowEnd, $hours);
            }

            throw new LogicException('The SLA deadline could not be calculated.');
        }

        /**
         * Whole business minutes between two instants (0 when `$to` is not after `$from`).
         */
        public static function businessMinutesBetween(CarbonInterface $from, CarbonInterface $to, SlaBusinessHours $hours): int
        {
            $limit = static::toTenantTime($to, $hours);
            $cursor = static::alignToWorkingTime(static::toTenantTime($from, $hours), $hours);
            $totalSeconds = 0;

            for ($iteration = 0; $iteration < static::MAX_ITERATIONS; $iteration++) {
                if ($cursor->greaterThanOrEqualTo($limit)) {
                    return intdiv($totalSeconds, 60);
                }

                $windowEnd = $hours->windowEnd($cursor);
                $segmentEnd = $windowEnd->lessThan($limit) ? $windowEnd : $limit;

                $totalSeconds += $segmentEnd->getTimestamp() - $cursor->getTimestamp();
                $cursor = static::alignToWorkingTime($windowEnd, $hours);
            }

            throw new LogicException('The business time could not be calculated.');
        }

        /**
         * Business minutes from `$from` to `$to`; negative when `$to` is earlier than `$from`.
         */
        public static function signedBusinessMinutesBetween(CarbonInterface $from, CarbonInterface $to, SlaBusinessHours $hours): int
        {
            if ($to->lessThan($from)) {
                return -static::businessMinutesBetween($to, $from, $hours);
            }

            return static::businessMinutesBetween($from, $to, $hours);
        }

        /**
         * First moment at or after `$moment` that lies inside a working window (UTC).
         */
        public static function nextWorkingMoment(CarbonInterface $moment, SlaBusinessHours $hours): CarbonImmutable
        {
            return static::alignToWorkingTime(static::toTenantTime($moment, $hours), $hours)->utc();
        }

        private static function toTenantTime(CarbonInterface $moment, SlaBusinessHours $hours): CarbonImmutable
        {
            return CarbonImmutable::instance($moment)->setTimezone($hours->timezone);
        }

        private static function alignToWorkingTime(CarbonImmutable $moment, SlaBusinessHours $hours): CarbonImmutable
        {
            $cursor = $moment;

            for ($iteration = 0; $iteration < static::MAX_ITERATIONS; $iteration++) {
                if (!$hours->isWorkingDay($cursor)) {
                    $cursor = $hours->windowStart($cursor->addDay());

                    continue;
                }

                $windowStart = $hours->windowStart($cursor);

                if ($cursor->lessThan($windowStart)) {
                    return $windowStart;
                }

                if ($cursor->lessThan($hours->windowEnd($cursor))) {
                    return $cursor;
                }

                $cursor = $hours->windowStart($cursor->addDay());
            }

            throw new LogicException('No working time was found.');
        }
    }
}
