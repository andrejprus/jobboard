<?php

namespace App\Queries\Geography;

use App\Enums\Geography\LocationKind;
use App\Models\Geography\Country;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class GeographicReferences
{
    public const KINDS = ['countries' => 'country', 'regions' => 'region', 'cities' => 'city'];

    /**
     * Render existing reference options from the canonical geographic directory.
     */
    public static function entries(string $kind, bool $includeInactive = false): Builder
    {
        $search = app(SearchLocationsQuery::class);
        $location = LocationKind::from(self::KINDS[$kind]);

        return self::project($location, $search->available($location->value, $includeInactive))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    public static function dictionaryPage(string $kind, ?string $search, int $pageSize, int $page): LengthAwarePaginator
    {
        $locations = app(SearchLocationsQuery::class);
        $location = LocationKind::from(self::KINDS[$kind]);

        return self::project($location, $locations->dictionaryCandidates($location->value, $search))
            ->orderBy('search_name')->orderBy('id')->paginate($pageSize, page: $page);
    }

    private static function project(LocationKind $kind, EloquentBuilder $query): Builder
    {
        $source = $query->toBase();
        $alias = match ($kind) {
            LocationKind::Country => 'NULL',
            LocationKind::Region => 'country_id',
            LocationKind::City => 'COALESCE(region_id, country_id)',
        };
        $parentKind = match ($kind) {
            LocationKind::Country => 'NULL',
            LocationKind::Region => "'countries'",
            LocationKind::City => "CASE WHEN region_id IS NOT NULL THEN 'regions' ELSE 'countries' END",
        };
        $columns = ['id', 'id as registry_id', 'name', 'search_name', 'labels', 'description', 'sort_order', 'is_active as active', 'created_at', 'updated_at'];
        if (Schema::hasColumn($query->getModel()->getTable(), 'description_labels')) {
            $columns[] = 'description_labels';
        }
        $source->select($columns)
            ->selectRaw("COALESCE(NULLIF(LOWER(code), ''), ? || id) AS code, {$alias} AS parent_id, {$parentKind} AS parent_kind", [$kind->value.'-']);

        return DB::query()->fromSub($source, 'registry');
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
