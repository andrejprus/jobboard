<?php

namespace App\Support\SystemHealth;

use App\Models\SystemHealth\SqliteSchemaEntry;
use Illuminate\Database\Eloquent\Builder;

final class SqliteQueryPlan
{
    /**
     * @param  Builder<*>  $query
     * @return array{indexes: list<array{table: string, index: string}>, temporary_sort: bool}
     */
    public static function inspect(Builder $query): array
    {
        $instructions = $query->explain();
        $reads = $instructions->filter(fn (object $step): bool => in_array($step->opcode, ['OpenRead', 'ReopenIdx'], true) && $step->p3 === 0);
        $seeks = $instructions->filter(fn (object $step): bool => in_array($step->opcode, ['SeekGE', 'SeekGT', 'SeekLE', 'SeekLT'], true))->pluck('p1');
        $pages = $reads->whereIn('p1', $seeks)->pluck('p2')->unique()->all();
        $indexes = SqliteSchemaEntry::on($query->getModel()->getConnectionName())->where('type', 'index')
            ->whereIn('rootpage', $pages)->orderBy('tbl_name')->orderBy('name')->get(['name', 'tbl_name']);

        return [
            'indexes' => array_values($indexes->map(fn (SqliteSchemaEntry $entry): array => [
                'table' => (string) $entry->getAttribute('tbl_name'), 'index' => (string) $entry->getAttribute('name'),
            ])->all()),
            'temporary_sort' => $instructions->contains(fn (object $step): bool => in_array($step->opcode, ['Sort', 'SorterSort'], true)),
        ];
    }
}
