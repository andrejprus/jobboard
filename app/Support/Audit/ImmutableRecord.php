<?php

namespace App\Support\Audit;

use LogicException;

/**
 * Makes an Eloquent model append-only: rows can be created but never updated or deleted through the model.
 * (Retention jobs may still prune old rows with a query builder `delete()`, which bypasses model events.)
 */
trait ImmutableRecord
{
    protected static function bootImmutableRecord(): void
    {
        static::updating(fn () => throw new LogicException(static::class.' rows are immutable.'));
        static::deleting(fn () => throw new LogicException(static::class.' rows cannot be deleted.'));
    }
}
