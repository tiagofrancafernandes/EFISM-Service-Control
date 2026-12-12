<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Kinds of entries of the immutable ticket timeline. Internal types are never exposed to clients.
 */
enum TimelineEntryType: string
{
    case PUBLIC_REPLY = 'public_reply';
    case INTERNAL_NOTE = 'internal_note';
    case STATUS_CHANGE = 'status_change';
    case ASSIGNMENT = 'assignment';
    case ATTACHMENT = 'attachment';
    case OS_CONVERTED = 'os_converted';
    case OS_STARTED = 'os_started';
    case OS_COMPLETED = 'os_completed';
    case OS_CANCELLED = 'os_cancelled';
    case SERVICE_RECORD = 'service_record';
    case SLA_BREACH = 'sla_breach';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, static::cases());
    }

    /**
     * Staff-only entries (clients and the public lookup never see them).
     */
    public function isInternal(): bool
    {
        return match ($this) {
            static::INTERNAL_NOTE,
            static::ASSIGNMENT,
            static::OS_CONVERTED,
            static::OS_STARTED,
            static::OS_COMPLETED,
            static::OS_CANCELLED,
            static::SERVICE_RECORD,
            static::SLA_BREACH => true,
            static::PUBLIC_REPLY,
            static::STATUS_CHANGE,
            static::ATTACHMENT => false,
        };
    }
}
