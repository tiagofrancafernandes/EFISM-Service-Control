<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Moment of the field visit a service order photo documents.
 */
enum ServiceOrderPhotoKind: string
{
    case BEFORE = 'before';
    case AFTER = 'after';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $kind): string => $kind->value, static::cases());
    }
}
