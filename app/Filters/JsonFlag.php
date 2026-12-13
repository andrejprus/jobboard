<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\MySqlConnection;

final class JsonFlag
{
    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public static function enabled(Builder $query, string $column, bool $value = true): Builder
    {
        $number = (int) $value;
        if (! $query->getModel()->getConnection() instanceof MySqlConnection) {
            return $query->whereIn($column, [$number, (string) $number]);
        }

        // MySQL extracts JSON flags as text. Numeric comparison can accidentally
        // accept a malformed value like "1abc". Check the scalar and its type.
        return $query->where(static fn (Builder $flag) => $flag->where($column, (string) $number)
            ->orWhere(static fn (Builder $boolean) => $boolean->where($column, $value ? 'true' : 'false')
                ->whereJsonContains($column, $value)));
    }
}
