<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\DTOs\SlaBusinessHours;
use App\Models\SlaSetting;

if (!class_exists(SlaSettingsService::class)) {
    /**
     * Reads and writes the business hours of the current tenant. A tenant that never configured them gets the
     * application defaults (Monday to Friday, 08:00-18:00, America/Sao_Paulo). Holidays are out of the MVP.
     */
    final class SlaSettingsService
    {
        /**
         * Per-tenant memo so a list of tickets does not query the single settings row once per ticket.
         *
         * @var array<string, SlaBusinessHours>
         */
        private static array $memo = [];

        public static function businessHours(): SlaBusinessHours
        {
            $key = static::memoKey();

            if (isset(static::$memo[$key])) {
                return static::$memo[$key];
            }

            $setting = SlaSetting::query()->first();

            if ($setting === null) {
                return static::$memo[$key] = SlaBusinessHours::defaults();
            }

            return static::$memo[$key] = new SlaBusinessHours(
                $setting->timezone,
                array_map('intval', $setting->working_days),
                $setting->start_time,
                $setting->end_time,
                $setting->warning_threshold_percent,
            );
        }

        public static function isConfigured(): bool
        {
            return SlaSetting::query()->exists();
        }

        /**
         * @param array{timezone: string, working_days: list<int>, start_time: string, end_time: string, warning_threshold_percent?: int} $data
         */
        public static function update(array $data): SlaBusinessHours
        {
            $setting = SlaSetting::query()->first() ?? new SlaSetting();

            $setting->fill([
                'timezone' => $data['timezone'],
                'working_days' => array_values(array_unique(array_map('intval', $data['working_days']))),
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'warning_threshold_percent' => $data['warning_threshold_percent'] ?? SlaBusinessHours::DEFAULT_WARNING_THRESHOLD_PERCENT,
            ]);
            $setting->save();

            static::flush();

            return static::businessHours();
        }

        public static function flush(): void
        {
            static::$memo = [];
        }

        private static function memoKey(): string
        {
            return (string) (tenant('id') ?? 'central');
        }
    }
}
