<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Eloquent builder of immutable models: bulk updates and deletes are refused.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class ImmutableBuilder extends Builder
{
    /**
     * @param array<string, mixed> $values
     */
    public function update(array $values): int
    {
        throw ImmutableRecordException::forModel($this->getModel()::class, 'updated');
    }

    public function delete(): mixed
    {
        throw ImmutableRecordException::forModel($this->getModel()::class, 'deleted');
    }

    public function forceDelete(): mixed
    {
        throw ImmutableRecordException::forModel($this->getModel()::class, 'deleted');
    }
}
