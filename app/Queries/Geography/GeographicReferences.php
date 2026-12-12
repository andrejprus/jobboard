<?php

namespace App\Queries\Geography;

use App\Enums\Geography\LocationKind;
use App\Filters\BooleanSearch;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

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

        return $search->available($location->value, $includeInactive)
            ->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    public static function dictionaryPage(string $kind, ?string $search, int $pageSize, int $page): LengthAwarePaginator
    {
        $locations = app(SearchLocationsQuery::class);
        $location = LocationKind::from(self::KINDS[$kind]);

        return $locations->dictionaryCandidates($location->value, $search)
            ->orderBy('search_name')->orderBy('id')->paginate($pageSize, page: $page)
            ->through(self::present(...));
    }

    public static function present(City|Country|Region $place): \stdClass
    {
        [$kind, $parent, $parentKind] = match (true) {
            $place instanceof Country => [LocationKind::Country, null, null],
            $place instanceof Region => [LocationKind::Region, $place->country_id, 'countries'],
            default => [LocationKind::City, $place->region_id ?? $place->country_id, $place->region_id === null ? 'countries' : 'regions'],
        };

        return (object) [
            'id' => $place->id, 'registry_id' => $place->id, 'name' => $place->name,
            'code' => filled($place->code) ? Str::lower((string) $place->code) : $kind->value.'-'.$place->id,
            'labels' => $place->getRawOriginal('labels'), 'description_labels' => $place->getRawOriginal('description_labels'),
            'description' => $place->description, 'sort_order' => $place->sort_order, 'active' => $place->is_active,
            'created_at' => $place->getRawOriginal('created_at'), 'updated_at' => $place->getRawOriginal('updated_at'),
            'parent_id' => $parent, 'parent_kind' => $parentKind,
        ];
    }

    public static function forParent(Builder $entries, string $kind, int $parent): void
    {
        match ($kind) {
            'countries' => $entries->whereKey([]),
            'regions' => $entries->where('country_id', $parent),
            default => $entries->where(fn (Builder $city) => $city->where('region_id', $parent)
                ->orWhere(fn (Builder $direct) => $direct->whereNull('region_id')->where('country_id', $parent))),
        };
    }

    public static function matchingReference(Builder $entries, string $kind, string $search): void
    {
        $prefix = self::KINDS[$kind].'-';
        $number = Str::after(Str::lower($search), $prefix);
        $normalized = GeographyNames::normalize($search);
        $entries->where(function (Builder $matches) use ($normalized, $prefix, $number, $search): void {
            BooleanSearch::whereContainsAny($matches, ['name', 'code'], [$search]);
            if ($normalized !== '') {
                BooleanSearch::whereContainsAny($matches, ['search_aliases'], [$normalized], 'or');
            }
            if (str_contains($prefix, Str::lower($search)) || ctype_digit($number)) {
                $matches->orWhere(function (Builder $fallback) use ($number): void {
                    $fallback->where(fn (Builder $withoutCode) => $withoutCode->whereNull('code')->orWhere('code', ''));
                    if (ctype_digit($number)) {
                        BooleanSearch::whereContains($fallback, $fallback->getModel()->getKeyName(), $number);
                    }
                });
            }
        });
    }

    /**
     * Old records stored a country code or display name rather than a foreign key.
     */
    public static function countryByName(string $value): ?Country
    {
        return Country::query()->where('is_active', true)
            ->where(static function (Builder $query) use ($value): void {
                $query->where('code', strtoupper($value))->orWhere('search_name', GeographyNames::normalize($value));
                BooleanSearch::whereCaseInsensitiveEquals($query, 'name', mb_strtolower($value), 'or');
            })
            ->first();
    }
}
