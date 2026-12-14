<?php

namespace App\Rules;

use Illuminate\Database\Eloquent\Builder;

final class BatchedIds
{
    /**
     * @param  array<array-key, int|string>  $ids  A list already validated as integers.
     * @return list<array-key>
     */
    public static function missing(array $ids, Builder $scope, string $column = 'id'): array
    {
        if ($ids === []) {
            return [];
        }

        $wanted = array_map(intval(...), $ids);
        $found = [];
        foreach (array_chunk(array_unique($wanted), 500) as $batch) {
            $found += array_fill_keys((clone $scope)->whereIn($column, $batch)->pluck($column)->all(), true);
        }

        return array_keys(array_filter($wanted, fn (int $id) => ! isset($found[$id])));
    }
}
