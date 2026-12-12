<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Channel through which a service (atendimento) was performed.
 */
enum ServiceChannel: string
{
    case PHONE = 'phone';
    case EMAIL = 'email';
    case IN_PERSON = 'in_person';
    case CHAT = 'chat';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $channel): string => $channel->value, static::cases());
    }
}
