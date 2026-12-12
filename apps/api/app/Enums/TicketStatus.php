<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of a ticket. The allowed transitions are the single source of truth of the state machine.
 */
enum TicketStatus: string
{
    case OPEN = 'open';
    case IN_PROGRESS = 'in_progress';
    case WAITING_CLIENT = 'waiting_client';
    case WAITING_PART = 'waiting_part';
    case RESOLVED = 'resolved';
    case CLOSED = 'closed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, static::cases());
    }

    /**
     * @return list<static>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            static::OPEN => [
                static::IN_PROGRESS,
                static::WAITING_CLIENT,
                static::WAITING_PART,
                static::RESOLVED,
                static::CLOSED,
            ],
            static::IN_PROGRESS => [
                static::WAITING_CLIENT,
                static::WAITING_PART,
                static::RESOLVED,
                static::CLOSED,
            ],
            static::WAITING_CLIENT, static::WAITING_PART => [
                static::IN_PROGRESS,
                static::RESOLVED,
                static::CLOSED,
            ],
            static::RESOLVED => [
                static::IN_PROGRESS,
                static::CLOSED,
            ],
            static::CLOSED => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Waiting states pause the SLA clock (handled by the SLA engine).
     */
    public function isWaiting(): bool
    {
        return $this === static::WAITING_CLIENT || $this === static::WAITING_PART;
    }

    public function isFinal(): bool
    {
        return $this === static::CLOSED;
    }
}
