<?php

namespace App\Queries\Geography;

use App\Models\Geography\Country;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class GeographicReferences
{
    public const KINDS = ['countries' => 'country', 'regions' => 'region', 'cities' => 'city'];

    /**
     * Render existing reference options from the canonical geographic directory.
     */
    public static function entries(string $kind, bool $includeInactive = false): Builder
    {
        $search = app(SearchLocationsQuery::class);
        $source = $search->available(self::KINDS[$kind], $includeInactive)->toBase();
        $alias = match ($kind) {
            'countries' => 'NULL',
            'regions' => 'country_id',
            'cities' => 'COALESCE(region_id, country_id)',
        };
        $parentKind = match ($kind) {
            'countries' => 'NULL',
            'regions' => "'countries'",
            'cities' => "CASE WHEN region_id IS NOT NULL THEN 'regions' ELSE 'countries' END",
        };
        $source->select(['id', 'id as registry_id', 'name', 'labels', 'description', 'sort_order', 'is_active as active', 'created_at', 'updated_at'])
            ->selectRaw("COALESCE(NULLIF(LOWER(code), ''), ? || id) AS code, {$alias} AS parent_id, {$parentKind} AS parent_kind", [self::KINDS[$kind].'-']);

        return DB::query()->fromSub($source, 'registry')->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    /**
     * Old records stored a country code or display name rather than a foreign key.
     */
    public static function countryByName(string $value): ?Country
    {
        return Country::query()->where('is_active', true)
            ->where(fn ($query) => $query->where('code', strtoupper($value))
                ->orWhere('search_name', GeographyNames::normalize($value))
                ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($value)]))
            ->first();
    }
}
