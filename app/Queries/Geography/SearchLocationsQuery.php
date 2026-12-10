<?php

namespace App\Queries\Geography;

use App\Enums\Geography\LocationKind;
use App\Enums\Geography\LocationSort;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SearchLocationsQuery
{
    public const MODELS = [LocationKind::Country->value => Country::class, LocationKind::Region->value => Region::class, LocationKind::City->value => City::class];

    private ?bool $indexedCitySearch = null;

    public function available(string $kind, bool $admin = false): Builder
    {
        $query = self::MODELS[$kind]::query();
        if ($admin) {
            return $query;
        }

        $query->where($query->getModel()->qualifyColumn('is_active'), true);
        if ($kind !== 'country') {
            $query->whereHas('country', fn (Builder $country) => $country->where('is_active', true));
        }
        if ($kind === 'city') {
            $query->where(fn (Builder $city) => $city->whereNull('region_id')->orWhereHas('region',
                fn (Builder $region) => $region->where('is_active', true)));
        }

        return $query;
    }

    public function country(string $key, bool $admin): Country
    {
        return $this->available('country', $admin)
            ->when(ctype_digit($key), fn (Builder $query) => $query->whereKey((int) $key),
                fn (Builder $query) => $query->where('code', strtoupper($key)))
            ->firstOrFail();
    }

    public function branch(string $kind, array $filters, bool $admin, ?string $countryKey = null, ?int $regionId = null): LengthAwarePaginator
    {
        $parent = match (true) {
            $countryKey !== null => $this->country($countryKey, $admin),
            $regionId !== null => $this->available('region', $admin)->findOrFail($regionId),
            default => null,
        };
        $query = $this->scope($kind, $filters, $admin, $parent);
        $this->decorate($query, $kind, $admin);

        if (($filters['sort'] ?? LocationSort::Default->value) === LocationSort::Default->value) {
            $query->orderBy('sort_order');
        }
        $query->orderBy('search_name')->orderBy('id');

        $load = fn () => $query->paginate((int) ($filters['per_page'] ?? 20), page: (int) ($filters['page'] ?? 1));
        if ($kind === 'country' && ! $admin && ! isset($filters['q'])) {
            $revision = Cache::get(GeographyNames::CACHE_REVISION, 'initial');
            $key = 'geography:countries:v2:'.$revision.':'.hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));
            $cached = Cache::remember($key, now()->addMinutes(10), function () use ($load): array {
                $page = $load();

                return [
                    'rows' => $page->getCollection()->map(fn (Country $country) => $country->getAttributes())->all(),
                    'total' => $page->total(),
                    'perPage' => $page->perPage(),
                    'page' => $page->currentPage(),
                ];
            });
            $country = new Country;
            $rows = array_map($country->newFromBuilder(...), $cached['rows']);

            return new LengthAwarePaginator($rows, $cached['total'], $cached['perPage'], $cached['page'], [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
            ]);
        }

        return $load();
    }

    public function detail(string $kind, int|string $key, bool $admin): Model
    {
        $query = $this->available($kind, $admin);
        if ($kind === 'country' && ! ctype_digit((string) $key)) {
            $query->where('code', strtoupper($key));
        } else {
            $query->whereKey((int) $key);
        }

        return $this->decorate($query, $kind, $admin, context: true)->firstOrFail();
    }

    public function dictionaryCandidates(string $kind, ?string $search): Builder
    {
        if ($kind === LocationKind::City->value && preg_match('/\Acity-([1-9][0-9]{0,17})\z/i', $search ?? '', $match) === 1) {
            return $this->available($kind, admin: true)->whereKey((int) $match[1])
                ->where(fn (Builder $query) => $query->whereNull('code')->orWhere('code', ''));
        }

        return $this->scope($kind, ['q' => $search], admin: true);
    }

    public function search(array $filters, bool $admin): LengthAwarePaginator
    {
        $kinds = isset($filters['kind']) ? [$filters['kind']] : array_keys(self::MODELS);
        $union = null;
        foreach ($kinds as $kind) {
            $part = $this->scope($kind, $filters, $admin)->select(['id', 'search_name', 'sort_order'])->selectRaw('? as kind', [$kind])->toBase();
            if ($union === null) {
                $union = $part;
            } else {
                $union->unionAll($part);
            }
        }

        $page = DB::query()->fromSub($union, 'locations')
            ->when(($filters['sort'] ?? null) === 'default', fn ($query) => $query->orderBy('sort_order'))
            ->orderBy('search_name')->orderBy('kind')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), page: (int) ($filters['page'] ?? 1));
        $groups = $page->getCollection()->groupBy('kind');
        $found = [];
        foreach ($groups as $kind => $rows) {
            $found[$kind] = $this->decorate($this->available($kind, $admin), $kind, $admin, context: true)
                ->whereKey($rows->pluck('id')->all())->get()->keyBy('id');
        }

        $page->setCollection($page->getCollection()->map(fn ($row) => $found[$row->kind]->get($row->id))->filter()->values());

        return $page;
    }

    private function scope(string $kind, array $filters, bool $admin, ?Model $parent = null): Builder
    {
        $query = $this->available($kind, $admin);
        if ($parent instanceof Country) {
            $query->where('country_id', $parent->id);
        }
        if ($parent instanceof Region) {
            $query->where('region_id', $parent->id);
        }
        if (isset($filters['id'])) {
            $query->whereKey((int) $filters['id']);
        }
        if ($kind === 'country' && isset($filters['code'])) {
            $query->where('code', strtoupper($filters['code']));
        }
        if ($kind === 'city' && isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        $term = GeographyNames::normalize(trim($filters['q'] ?? ''));
        if ($term !== '' && $kind === 'city' && $this->hasCitySearchIndex()) {
            $query->whereIn('id', DB::table('geography_city_search')->select('rowid')
                ->whereRaw('geography_city_search MATCH ?', ['"'.$term.'"*']));
        } elseif ($term !== '') {
            $query->where(function (Builder $names) use ($kind, $term, $filters): void {
                $names->where(fn (Builder $prefix) => $prefix->where('search_name', '>=', $term)
                    ->where('search_name', '<', $term."\u{10FFFF}"))
                    ->orWhere('search_aliases', 'like', '% '.$term.'%');
                if ($kind !== 'city') {
                    $names->orWhere('code', strtoupper(trim($filters['q'])));
                }
            });
        }

        return $query;
    }

    private function hasCitySearchIndex(): bool
    {
        return $this->indexedCitySearch ??= DB::getDriverName() === 'sqlite'
            && DB::table('sqlite_schema')->where('name', 'geography_city_search')->exists();
    }

    public function decorate(Builder $query, string $kind, bool $admin, bool $context = false): Builder
    {
        $active = fn (Builder $child) => $child->when(! $admin,
            fn (Builder $active) => $active->where($active->getModel()->qualifyColumn('is_active'), true));

        return match ($kind) {
            'country' => $query->withCount([
                'regions' => $active,
                'cities' => fn (Builder $cities) => $active($cities)->when(! $admin,
                    fn (Builder $regional) => $regional->where('regions.is_active', true)),
                'directCities' => $active,
            ]),
            'region' => $query->withCount(['cities' => $active])->when($context, fn (Builder $region) => $region->with('country')),
            'city' => $query->when($context, fn (Builder $city) => $city->with(['country', 'region'])),
        };
    }
}
