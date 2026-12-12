<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of a service order (ordem de servico). The allowed transitions are the single source of truth.
 */
enum ServiceOrderStatus: string
{
    case PENDING = 'pending';
    case SCHEDULED = 'scheduled';
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, static::cases());
    }

    /**
     * Statuses that still represent work to be done (a ticket may have only one of them without justification).
     *
     * @return list<static>
     */
    public static function active(): array
    {
        return [static::PENDING, static::SCHEDULED, static::IN_PROGRESS];
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return array_map(static fn (self $status): string => $status->value, static::active());
    }

    /**
     * @return list<static>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            static::PENDING => [static::SCHEDULED, static::IN_PROGRESS, static::CANCELLED],
            static::SCHEDULED => [static::SCHEDULED, static::IN_PROGRESS, static::CANCELLED],
            static::IN_PROGRESS => [static::COMPLETED, static::CANCELLED],
            static::COMPLETED, static::CANCELLED => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isActive(): bool
    {
        return in_array($this, static::active(), true);
    }

    public function isFinal(): bool
    {
        return $this === static::COMPLETED || $this === static::CANCELLED;
    }
}
