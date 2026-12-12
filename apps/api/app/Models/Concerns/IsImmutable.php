<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\ImmutableRecordException;
use App\Models\ImmutableBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Append-only audit records: rows are created once and can never be updated or deleted through Eloquent
 * (model events) nor through bulk query-builder calls on the model.
 */
trait IsImmutable
{
    public static function bootIsImmutable(): void
    {
        static::updating(static function ($model): never {
            throw ImmutableRecordException::forModel($model::class, 'updated');
        });

        static::deleting(static function ($model): never {
            throw ImmutableRecordException::forModel($model::class, 'deleted');
        });
    }

    /**
     * Only `created_at` exists on these tables.
     */
    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }

    /**
     * @param \Illuminate\Database\Query\Builder $query
     *
     * @return Builder<static>
     */
    public function newEloquentBuilder($query): Builder
    {
        return new ImmutableBuilder($query);
    }
}
