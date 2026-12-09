<?php

namespace App\Queries\JobCategories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class NativeReferences
{
    public static function active(Builder $query, string $table, string $kind): Builder
    {
        return $query->whereNotExists(fn (Builder $inactive) => $inactive->selectRaw('1')
            ->from('reference_entries as registry')->whereColumn('registry.native_id', $table.'.id')
            ->where('registry.kind', $kind)->where('registry.active', false));
    }

    public static function exists(string $table, string $kind): Exists
    {
        return Rule::exists($table, 'id')->where(fn (Builder $query) => self::active($query, $table, $kind));
    }

    public function choices(string $table, string $kind, string $locale): array
    {
        return self::active(DB::table($table), $table, $kind)->leftJoin('reference_entries as registry', fn ($join) => $join
            ->on('registry.native_id', '=', $table.'.id')->where('registry.kind', $kind))
            ->orderByRaw('COALESCE(registry.sort_order, 0)')->orderBy($table.'.id')
            ->get([$table.'.id', $table.'.name', $table.'.slug', 'registry.labels'])
            ->map(function ($record) use ($locale): array {
                $labels = json_decode($record->labels ?? '{}', true);

                return ['id' => $record->id, 'name' => $labels[$locale] ?? $record->name, 'slug' => $record->slug];
            })->all();
    }
}
