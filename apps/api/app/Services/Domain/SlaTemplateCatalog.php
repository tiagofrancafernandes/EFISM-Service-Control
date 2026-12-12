<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\DTOs\SlaBusinessHours;
use App\Enums\TicketPriority;

if (!class_exists(SlaTemplateCatalog::class)) {
    /**
     * Ready-made SLA policies a tenant can import and adapt. Targets expressed in business days are converted
     * with the length of the tenant business day, so "D+1" always means one working day of that tenant.
     */
    final class SlaTemplateCatalog
    {
        /**
         * @return array<string, array{key: string, name: string, criteria: string, priority: TicketPriority, first_response_minutes: int, resolution_minutes: int|null, resolution_business_days: int|null}>
         */
        public static function definitions(): array
        {
            return [
                'urgent' => [
                    'key' => 'urgent',
                    'name' => 'Urgent',
                    'criteria' => 'System down or serious failure of the main operation with no workaround '
                        . '(blocking error in the core flow or risk of data loss).',
                    'priority' => TicketPriority::CRITICAL,
                    'first_response_minutes' => 120,
                    // Target is 4 to 8 business hours: the upper bound is the breach limit.
                    'resolution_minutes' => 480,
                    'resolution_business_days' => null,
                ],
                'medium' => [
                    'key' => 'medium',
                    'name' => 'Medium',
                    'criteria' => 'Relevant feature failing, but a temporary operational workaround exists '
                        . 'for the team to keep working.',
                    'priority' => TicketPriority::MEDIUM,
                    'first_response_minutes' => 240,
                    'resolution_minutes' => null,
                    'resolution_business_days' => 1,
                ],
                'normal' => [
                    'key' => 'normal',
                    'name' => 'Normal',
                    'criteria' => 'Cosmetic adjustments, small improvements, usage questions or visual '
                        . 'failures with no impact on the operation.',
                    'priority' => TicketPriority::LOW,
                    'first_response_minutes' => 480,
                    'resolution_minutes' => null,
                    'resolution_business_days' => 2,
                ],
            ];
        }

        /**
         * @return list<string>
         */
        public static function keys(): array
        {
            return array_keys(static::definitions());
        }

        /**
         * Template with its targets already converted to minutes for the given business hours.
         *
         * @return array{key: string, name: string, criteria: string, priority: string, first_response_minutes: int, resolution_minutes: int}|null
         */
        public static function find(string $key, SlaBusinessHours $hours): ?array
        {
            $definition = static::definitions()[$key] ?? null;

            if ($definition === null) {
                return null;
            }

            return static::adapt($definition, $hours);
        }

        /**
         * @return list<array{key: string, name: string, criteria: string, priority: string, first_response_minutes: int, resolution_minutes: int}>
         */
        public static function all(SlaBusinessHours $hours): array
        {
            return array_values(array_map(
                static fn (array $definition): array => static::adapt($definition, $hours),
                static::definitions(),
            ));
        }

        /**
         * @param array{key: string, name: string, criteria: string, priority: TicketPriority, first_response_minutes: int, resolution_minutes: int|null, resolution_business_days: int|null} $definition
         *
         * @return array{key: string, name: string, criteria: string, priority: string, first_response_minutes: int, resolution_minutes: int}
         */
        private static function adapt(array $definition, SlaBusinessHours $hours): array
        {
            $resolution = $definition['resolution_minutes']
                ?? ((int) $definition['resolution_business_days'] * $hours->dayLengthMinutes());

            return [
                'key' => $definition['key'],
                'name' => $definition['name'],
                'criteria' => $definition['criteria'],
                'priority' => $definition['priority']->value,
                'first_response_minutes' => $definition['first_response_minutes'],
                'resolution_minutes' => $resolution,
            ];
        }
    }
}
