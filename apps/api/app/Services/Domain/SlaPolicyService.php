<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\DTOs\SlaBusinessHours;
use App\Enums\TicketPriority;
use App\Models\SlaPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

if (!class_exists(SlaPolicyService::class)) {
    /**
     * Manages the SLA policies of the current tenant and keeps the "exactly one default" invariant:
     * the first active policy becomes the default, the default can only be replaced (never removed,
     * deactivated or unset), and the database refuses a second default through a partial unique index.
     */
    final class SlaPolicyService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        public const MAX_MINUTES = 525600;

        /**
         * @param array<string, mixed> $filters search, is_active, priority
         *
         * @return LengthAwarePaginator<int, SlaPolicy>
         */
        public static function paginate(array $filters, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = SlaPolicy::query();

            $search = trim((string) ($filters['search'] ?? ''));

            if ($search !== '') {
                $query->where('name', 'ilike', '%' . addcslashes($search, '%_\\') . '%');
            }

            if (isset($filters['is_active'])) {
                $query->where('is_active', (bool) $filters['is_active']);
            }

            if (isset($filters['priority'])) {
                $query->where('priority', (string) $filters['priority']);
            }

            return $query
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        public static function defaultPolicy(): ?SlaPolicy
        {
            return SlaPolicy::query()->where('is_default', true)->first();
        }

        /**
         * Policy that frames a ticket: the explicitly chosen one, else the active policy of the ticket priority,
         * else the tenant default. Null when the tenant has no usable policy at all.
         */
        public static function resolveFor(TicketPriority $priority, ?int $explicitPolicyId = null): ?SlaPolicy
        {
            if ($explicitPolicyId !== null) {
                $explicit = SlaPolicy::query()->whereKey($explicitPolicyId)->where('is_active', true)->first();

                if ($explicit !== null) {
                    return $explicit;
                }
            }

            $matching = SlaPolicy::query()
                ->where('is_active', true)
                ->where('priority', $priority->value)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();

            if ($matching !== null) {
                return $matching;
            }

            return SlaPolicy::query()->where('is_default', true)->where('is_active', true)->first();
        }

        /**
         * @param array<string, mixed> $data name, criteria, priority, first_response_minutes, resolution_minutes,
         *                                   is_default, is_active
         *
         * @throws ValidationException
         */
        public static function create(array $data): SlaPolicy
        {
            static::guardTargets((int) $data['first_response_minutes'], (int) $data['resolution_minutes']);

            return DB::transaction(static function () use ($data): SlaPolicy {
                $isActive = (bool) ($data['is_active'] ?? true);
                $wantsDefault = (bool) ($data['is_default'] ?? false);

                if ($wantsDefault && !$isActive) {
                    throw static::invalid('is_default', 'An inactive policy cannot be the default.');
                }

                $becomesDefault = $isActive && ($wantsDefault || static::defaultPolicy() === null);

                if ($becomesDefault) {
                    static::clearDefault();
                }

                $policy = new SlaPolicy();
                $policy->fill(array_merge($data, [
                    'is_default' => $becomesDefault,
                    'is_active' => $isActive,
                ]));
                $policy->save();

                return $policy->refresh();
            });
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        public static function update(SlaPolicy $policy, array $data): SlaPolicy
        {
            static::guardTargets(
                (int) ($data['first_response_minutes'] ?? $policy->first_response_minutes),
                (int) ($data['resolution_minutes'] ?? $policy->resolution_minutes),
            );
            static::guardDefaultFlags($policy, $data);

            return DB::transaction(static function () use ($policy, $data): SlaPolicy {
                $becomesDefault = !$policy->is_default && (bool) ($data['is_default'] ?? false);

                if ($becomesDefault) {
                    static::clearDefault();
                }

                $policy->fill($data);
                $policy->save();

                return $policy->refresh();
            });
        }

        /**
         * @throws ValidationException
         */
        public static function setDefault(SlaPolicy $policy): SlaPolicy
        {
            if (!$policy->is_active) {
                throw static::invalid('is_default', 'An inactive policy cannot be the default.');
            }

            return DB::transaction(static function () use ($policy): SlaPolicy {
                static::clearDefault();

                $policy->is_default = true;
                $policy->save();

                return $policy->refresh();
            });
        }

        /**
         * @throws ValidationException
         */
        public static function delete(SlaPolicy $policy): void
        {
            if ($policy->is_default) {
                throw static::invalid('policy', 'The default policy cannot be deleted. Choose another default first.');
            }

            $policy->delete();
        }

        /**
         * Creates policies from catalog templates, optionally adapted. The first policy of a tenant without
         * default becomes the default.
         *
         * @param list<array<string, mixed>> $selection each item: key and optional name, first_response_minutes,
         *                                              resolution_minutes, is_default
         *
         * @return Collection<int, SlaPolicy>
         *
         * @throws ValidationException
         */
        public static function importTemplates(array $selection): Collection
        {
            $hours = SlaSettingsService::businessHours();
            $drafts = [];

            foreach ($selection as $index => $item) {
                $drafts[] = static::buildDraft($index, $item, $hours);
            }

            return DB::transaction(static function () use ($drafts): Collection {
                $created = new Collection();

                foreach ($drafts as $draft) {
                    $created->push(static::create($draft));
                }

                return $created;
            });
        }

        /**
         * @param array<string, mixed> $item
         *
         * @return array<string, mixed>
         *
         * @throws ValidationException
         */
        private static function buildDraft(int $index, array $item, SlaBusinessHours $hours): array
        {
            $template = SlaTemplateCatalog::find((string) $item['key'], $hours);

            if ($template === null) {
                throw static::invalid('templates.' . $index . '.key', 'Unknown SLA template.');
            }

            $name = (string) ($item['name'] ?? $template['name']);

            if (SlaPolicy::query()->where('name', $name)->exists()) {
                throw static::invalid('templates.' . $index . '.name', 'A policy named "' . $name . '" already exists.');
            }

            return [
                'name' => $name,
                'criteria' => $template['criteria'],
                'priority' => $template['priority'],
                'first_response_minutes' => (int) ($item['first_response_minutes'] ?? $template['first_response_minutes']),
                'resolution_minutes' => (int) ($item['resolution_minutes'] ?? $template['resolution_minutes']),
                'is_default' => (bool) ($item['is_default'] ?? false),
                'is_active' => true,
            ];
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        private static function guardDefaultFlags(SlaPolicy $policy, array $data): void
        {
            $finalActive = (bool) ($data['is_active'] ?? $policy->is_active);
            $finalDefault = (bool) ($data['is_default'] ?? $policy->is_default);

            if ($finalDefault && !$finalActive) {
                throw static::invalid('is_active', 'The default policy cannot be inactive. Choose another default first.');
            }

            if ($policy->is_default && !$finalDefault) {
                throw static::invalid('is_default', 'A tenant always keeps one default policy. Mark another policy as default instead.');
            }
        }

        /**
         * @throws ValidationException
         */
        private static function guardTargets(int $firstResponseMinutes, int $resolutionMinutes): void
        {
            if ($resolutionMinutes >= $firstResponseMinutes) {
                return;
            }

            throw static::invalid('resolution_minutes', 'The resolution target cannot be shorter than the first response target.');
        }

        private static function clearDefault(): void
        {
            SlaPolicy::query()->where('is_default', true)->update(['is_default' => false]);
        }

        private static function invalid(string $field, string $message): ValidationException
        {
            return ValidationException::withMessages([$field => [$message]]);
        }
    }
}
