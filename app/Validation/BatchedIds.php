<?php

namespace App\Validation;

use Illuminate\Database\Query\Builder;

final class BatchedIds
{
    /**
     * @param  array<array-key, int|string>  $ids  A bounded list already checked as integers.
     * @return list<array-key>
     */
    public static function missing(array $ids, Builder $scope, string $column = 'id'): array
    {
        if ($ids === []) {
            return [];
        }

        $wanted = array_map(intval(...), $ids);
        $found = array_fill_keys($scope->whereIn($column, array_unique($wanted))->pluck($column)->all(), true);

        return array_keys(array_filter($wanted, fn (int $id) => ! isset($found[$id])));
    }
}
