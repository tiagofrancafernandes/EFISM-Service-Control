<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTOs\SlaBusinessHours;
use App\Services\Domain\SlaCalculatorService;
use App\Services\Domain\SlaTemplateCatalog;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fixed calendar used below (2026): Fri 11 Dec, Sat 12 Dec, Sun 13 Dec, Mon 14 Dec, Tue 15 Dec, Wed 16 Dec.
 * Business hours: Monday to Friday, 08:00-18:00 (600 minutes a day).
 */
class SlaCalculatorServiceTest extends TestCase
{
    private function utcHours(): SlaBusinessHours
    {
        return new SlaBusinessHours('UTC', [1, 2, 3, 4, 5], '08:00', '18:00');
    }

    private function at(string $moment, string $timezone = 'UTC'): CarbonImmutable
    {
        return CarbonImmutable::parse($moment, $timezone);
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function additionCases(): array
    {
        return [
            'inside the same day' => ['2026-12-14 09:00', 120, '2026-12-14 11:00'],
            'ends exactly at the end of the day (no rollover)' => ['2026-12-14 16:00', 120, '2026-12-14 18:00'],
            'one minute past the end rolls over to the next day' => ['2026-12-14 16:00', 121, '2026-12-15 08:01'],
            'day rollover' => ['2026-12-14 17:00', 120, '2026-12-15 09:00'],
            'two full days' => ['2026-12-14 09:00', 1200, '2026-12-16 09:00'],
            'weekend is skipped' => ['2026-12-11 17:00', 120, '2026-12-14 09:00'],
            'started before opening hours' => ['2026-12-14 06:00', 60, '2026-12-14 09:00'],
            'started after closing hours' => ['2026-12-14 20:00', 60, '2026-12-15 09:00'],
            'started exactly at closing time' => ['2026-12-11 18:00', 30, '2026-12-14 08:30'],
            'started on a Saturday' => ['2026-12-12 10:00', 60, '2026-12-14 09:00'],
            'started on a Sunday night' => ['2026-12-13 23:59', 30, '2026-12-14 08:30'],
            'zero minutes outside hours aligns to the next opening' => ['2026-12-12 10:00', 0, '2026-12-14 08:00'],
            'zero minutes inside hours stays' => ['2026-12-14 10:15', 0, '2026-12-14 10:15'],
            'whole week of business time' => ['2026-12-14 08:00', 3000, '2026-12-18 18:00'],
            'week spanning over the weekend' => ['2026-12-14 08:00', 3001, '2026-12-21 08:01'],
        ];
    }

    #[DataProvider('additionCases')]
    public function testAddBusinessMinutesHappyPath(string $from, int $minutes, string $expected): void
    {
        $result = SlaCalculatorService::addBusinessMinutes($this->at($from), $minutes, $this->utcHours());

        $this->assertSame($expected, $result->format('Y-m-d H:i'));
        $this->assertSame('UTC', $result->timezoneName);
    }

    public function testNegativeMinutesAreTreatedAsZeroSadPath(): void
    {
        $result = SlaCalculatorService::addBusinessMinutes($this->at('2026-12-14 10:00'), -50, $this->utcHours());

        $this->assertSame('2026-12-14 10:00', $result->format('Y-m-d H:i'));
    }

    public function testTenantTimezoneDecidesTheWorkingWindowHappyPath(): void
    {
        $hours = new SlaBusinessHours('America/Sao_Paulo', [1, 2, 3, 4, 5], '08:00', '18:00');

        // 12:00 UTC is 09:00 in Sao Paulo (UTC-3): still inside the window.
        $inside = SlaCalculatorService::addBusinessMinutes($this->at('2026-12-14 12:00'), 120, $hours);
        $this->assertSame('2026-12-14 14:00', $inside->format('Y-m-d H:i'));

        // 20:00 UTC is 17:00 local: one hour left today, the rest at 08:00-09:00 local (11:00-12:00 UTC) tomorrow.
        $rollover = SlaCalculatorService::addBusinessMinutes($this->at('2026-12-14 20:00'), 120, $hours);
        $this->assertSame('2026-12-15 12:00', $rollover->format('Y-m-d H:i'));

        // 01:00 UTC on Tuesday is still Monday 22:00 local: outside hours, so it waits until Tuesday 08:00 local.
        $lateNight = SlaCalculatorService::addBusinessMinutes($this->at('2026-12-15 01:00'), 60, $hours);
        $this->assertSame('2026-12-15 12:00', $lateNight->format('Y-m-d H:i'));
    }

    public function testDifferentTimezonesGiveDifferentDeadlinesForTheSameInstantHappyPath(): void
    {
        $instant = $this->at('2026-12-14 22:00');

        $saoPaulo = SlaCalculatorService::addBusinessMinutes(
            $instant,
            60,
            new SlaBusinessHours('America/Sao_Paulo', [1, 2, 3, 4, 5], '08:00', '18:00'),
        );
        $utc = SlaCalculatorService::addBusinessMinutes($instant, 60, $this->utcHours());

        $this->assertSame('2026-12-15 12:00', $saoPaulo->format('Y-m-d H:i'));
        $this->assertSame('2026-12-15 09:00', $utc->format('Y-m-d H:i'));
    }

    public function testCustomWorkingDaysIncludeSaturdayHappyPath(): void
    {
        $hours = new SlaBusinessHours('UTC', [1, 2, 3, 4, 5, 6], '09:00', '13:00');

        $result = SlaCalculatorService::addBusinessMinutes($this->at('2026-12-11 12:00'), 120, $hours);

        // 60 minutes left on Friday, 60 on Saturday morning.
        $this->assertSame('2026-12-12 10:00', $result->format('Y-m-d H:i'));
    }

    public function testResultIsDeterministicHappyPath(): void
    {
        $first = SlaCalculatorService::addBusinessMinutes($this->at('2026-12-11 16:20'), 777, $this->utcHours());
        $second = SlaCalculatorService::addBusinessMinutes($this->at('2026-12-11 16:20'), 777, $this->utcHours());

        $this->assertTrue($first->equalTo($second));
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function differenceCases(): array
    {
        return [
            'same day' => ['2026-12-14 09:00', '2026-12-14 11:30', 150],
            'across the end of the day' => ['2026-12-14 17:00', '2026-12-15 09:00', 120],
            'across the weekend' => ['2026-12-11 17:00', '2026-12-14 09:00', 120],
            'a whole weekend only' => ['2026-12-12 00:00', '2026-12-14 08:00', 0],
            'before opening to after closing' => ['2026-12-14 03:00', '2026-12-14 23:00', 600],
            'a full week' => ['2026-12-14 00:00', '2026-12-21 00:00', 3000],
            'same instant' => ['2026-12-14 10:00', '2026-12-14 10:00', 0],
            'seconds are truncated' => ['2026-12-14 10:00:00', '2026-12-14 10:00:59', 0],
        ];
    }

    #[DataProvider('differenceCases')]
    public function testBusinessMinutesBetweenHappyPath(string $from, string $to, int $expected): void
    {
        $this->assertSame(
            $expected,
            SlaCalculatorService::businessMinutesBetween($this->at($from), $this->at($to), $this->utcHours()),
        );
    }

    public function testBusinessMinutesBetweenIsZeroWhenReversedSadPath(): void
    {
        $this->assertSame(
            0,
            SlaCalculatorService::businessMinutesBetween($this->at('2026-12-14 11:00'), $this->at('2026-12-14 09:00'), $this->utcHours()),
        );
    }

    public function testSignedDifferenceIsNegativeWhenOverdueHappyPath(): void
    {
        $this->assertSame(
            -120,
            SlaCalculatorService::signedBusinessMinutesBetween($this->at('2026-12-15 09:00'), $this->at('2026-12-14 17:00'), $this->utcHours()),
        );
        $this->assertSame(
            120,
            SlaCalculatorService::signedBusinessMinutesBetween($this->at('2026-12-14 17:00'), $this->at('2026-12-15 09:00'), $this->utcHours()),
        );
    }

    public function testAdditionAndDifferenceAreInverseOperationsHappyPath(): void
    {
        $from = $this->at('2026-12-11 15:45');

        foreach ([1, 59, 600, 601, 1234, 4000] as $minutes) {
            $due = SlaCalculatorService::addBusinessMinutes($from, $minutes, $this->utcHours());

            $this->assertSame($minutes, SlaCalculatorService::businessMinutesBetween($from, $due, $this->utcHours()), (string) $minutes);
        }
    }

    public function testNextWorkingMomentHappyPath(): void
    {
        $hours = $this->utcHours();

        $this->assertSame('2026-12-14 08:00', SlaCalculatorService::nextWorkingMoment($this->at('2026-12-12 12:00'), $hours)->format('Y-m-d H:i'));
        $this->assertSame('2026-12-14 10:00', SlaCalculatorService::nextWorkingMoment($this->at('2026-12-14 10:00'), $hours)->format('Y-m-d H:i'));
        $this->assertSame('2026-12-15 08:00', SlaCalculatorService::nextWorkingMoment($this->at('2026-12-14 18:00'), $hours)->format('Y-m-d H:i'));
    }

    /**
     * @return array<string, array{string, list<int>, string, string}>
     */
    public static function invalidHours(): array
    {
        return [
            'unknown timezone' => ['Mars/Olympus', [1], '08:00', '18:00'],
            'no working day' => ['UTC', [], '08:00', '18:00'],
            'day out of range' => ['UTC', [0, 1], '08:00', '18:00'],
            'day above seven' => ['UTC', [8], '08:00', '18:00'],
            'end before start' => ['UTC', [1], '18:00', '08:00'],
            'end equals start' => ['UTC', [1], '08:00', '08:00'],
            'malformed time' => ['UTC', [1], '8am', '18:00'],
            'impossible time' => ['UTC', [1], '08:00', '25:00'],
        ];
    }

    /**
     * @param list<int> $days
     */
    #[DataProvider('invalidHours')]
    public function testInvalidBusinessHoursAreRejectedSadPath(string $timezone, array $days, string $start, string $end): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SlaBusinessHours($timezone, $days, $start, $end);
    }

    public function testDefaultBusinessHoursHappyPath(): void
    {
        $hours = SlaBusinessHours::defaults();

        $this->assertSame('America/Sao_Paulo', $hours->timezone);
        $this->assertSame([1, 2, 3, 4, 5], $hours->workingDays);
        $this->assertSame(600, $hours->dayLengthMinutes());
        $this->assertSame(80, $hours->warningThresholdPercent);
    }

    public function testTemplateCatalogMatchesTheBusinessDayOfTheTenantHappyPath(): void
    {
        $default = SlaTemplateCatalog::all($this->utcHours());
        $shortDay = SlaTemplateCatalog::all(new SlaBusinessHours('UTC', [1, 2, 3, 4, 5], '09:00', '13:00'));

        $byKey = static fn (array $list): array => array_column($list, null, 'key');

        $this->assertSame([120, 480], [$byKey($default)['urgent']['first_response_minutes'], $byKey($default)['urgent']['resolution_minutes']]);
        $this->assertSame([240, 600], [$byKey($default)['medium']['first_response_minutes'], $byKey($default)['medium']['resolution_minutes']]);
        $this->assertSame([480, 1200], [$byKey($default)['normal']['first_response_minutes'], $byKey($default)['normal']['resolution_minutes']]);

        // D+1 and D+2 follow the shorter business day; fixed-hour targets do not change.
        $this->assertSame(240, $byKey($shortDay)['medium']['resolution_minutes']);
        $this->assertSame(480, $byKey($shortDay)['normal']['resolution_minutes']);
        $this->assertSame(480, $byKey($shortDay)['urgent']['resolution_minutes']);
    }

    public function testUnknownTemplateIsNotFoundSadPath(): void
    {
        $this->assertNull(SlaTemplateCatalog::find('nope', $this->utcHours()));
        $this->assertSame(['urgent', 'medium', 'normal'], SlaTemplateCatalog::keys());
    }
}
