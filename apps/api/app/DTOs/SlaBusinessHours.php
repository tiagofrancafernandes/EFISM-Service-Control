<?php

declare(strict_types=1);

namespace App\DTOs;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Business hours of a tenant: the same daily window on every working day, evaluated in the tenant timezone.
 */
final class SlaBusinessHours
{
    public const DEFAULT_TIMEZONE = 'America/Sao_Paulo';

    /**
     * ISO-8601 week days (1 = Monday ... 7 = Sunday).
     *
     * @var list<int>
     */
    public const DEFAULT_WORKING_DAYS = [1, 2, 3, 4, 5];

    public const DEFAULT_START_TIME = '08:00';

    public const DEFAULT_END_TIME = '18:00';

    public const DEFAULT_WARNING_THRESHOLD_PERCENT = 80;

    /**
     * @var list<int>
     */
    public readonly array $workingDays;

    public readonly int $startMinute;

    public readonly int $endMinute;

    /**
     * @param list<int> $workingDays ISO-8601 week days
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public readonly string $timezone,
        array $workingDays,
        string $startTime,
        string $endTime,
        public readonly int $warningThresholdPercent = self::DEFAULT_WARNING_THRESHOLD_PERCENT,
    ) {
        $days = array_values(array_unique($workingDays));
        sort($days);

        if ($days === [] || min($days) < 1 || max($days) > 7) {
            throw new InvalidArgumentException('Working days must be ISO week days between 1 and 7.');
        }

        $this->workingDays = $days;
        $this->startMinute = static::parseTime($startTime);
        $this->endMinute = static::parseTime($endTime);

        if ($this->endMinute <= $this->startMinute) {
            throw new InvalidArgumentException('The end of the business day must be after its start.');
        }

        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException('Unknown timezone: ' . $timezone);
        }
    }

    public static function defaults(): static
    {
        return new static(
            static::DEFAULT_TIMEZONE,
            static::DEFAULT_WORKING_DAYS,
            static::DEFAULT_START_TIME,
            static::DEFAULT_END_TIME,
        );
    }

    /**
     * Length of one business day, e.g. 600 for 08:00-18:00.
     */
    public function dayLengthMinutes(): int
    {
        return $this->endMinute - $this->startMinute;
    }

    public function isWorkingDay(CarbonImmutable $moment): bool
    {
        return in_array($moment->dayOfWeekIso, $this->workingDays, true);
    }

    public function windowStart(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->startOfDay()->addMinutes($this->startMinute);
    }

    public function windowEnd(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->startOfDay()->addMinutes($this->endMinute);
    }

    private static function parseTime(string $time): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches) !== 1) {
            throw new InvalidArgumentException('Invalid time, expected HH:MM: ' . $time);
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }
}
