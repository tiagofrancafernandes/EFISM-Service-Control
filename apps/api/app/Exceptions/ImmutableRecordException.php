<?php

declare(strict_types=1);

namespace App\Exceptions;

use LogicException;

/**
 * Raised when code tries to change or remove an append-only (audit) record.
 */
final class ImmutableRecordException extends LogicException
{
    public static function forModel(string $model, string $operation): self
    {
        return new self(sprintf('%s records are immutable and cannot be %s.', class_basename($model), $operation));
    }
}
