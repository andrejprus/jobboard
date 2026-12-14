<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Geography\LocationFilters;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Queries\Geography\SearchLocationsQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class JobDiscoveryGeography
{
    private const BRANCH_FIELDS = ['id', 'name', 'labels', 'description', 'description_labels', 'sort_order as discovery_sort_order'];

    public function __construct(private SearchLocationsQuery $locations) {}

    /** @return list<array{kind: JobDiscoveryKind, entry: object}> */
    public function hierarchy(JobDiscoveryKind $kind, int $id): array
    {
        $entry = match ($kind) {
            JobDiscoveryKind::Countries => $this->locations->available('country')->find($id),
            JobDiscoveryKind::Regions => $this->locations->available('region')->with('country')->find($id),
            JobDiscoveryKind::Cities => $this->locations->available('city')->with(['country', 'region', 'coverImage.asset'])->find($id),
            default => null,
        } ?? abort(404);

        $hierarchy = [];
        if ($entry instanceof City || $entry instanceof Region) {
            $hierarchy[] = ['kind' => JobDiscoveryKind::Countries, 'entry' => $entry->country];
        }
        if ($entry instanceof City && $entry->region !== null) {
            $hierarchy[] = ['kind' => JobDiscoveryKind::Regions, 'entry' => $entry->region];
        }

        return [...$hierarchy, ['kind' => $kind, 'entry' => $entry]];
    }

    /**
     * @param  array{country: ?Country, region: ?Region, city: ?City}  $location
     * @return Builder<Country>|Builder<Region>|Builder<City>
     */
    public function directory(JobDiscoveryKind $kind, array $location): Builder
    {
        $branches = match ($kind) {
            JobDiscoveryKind::Countries => $this->locations->available('country')->select([...self::BRANCH_FIELDS, 'code']),
            JobDiscoveryKind::Regions => $this->locations->available('region')->whereBelongsTo($location['country'])
                ->select([...self::BRANCH_FIELDS, 'country_id', 'code']),
            JobDiscoveryKind::Cities => $this->locations->available('city')->whereBelongsTo($location['country'])
                ->when($location['region'] !== null, fn (Builder $query) => $query->whereBelongsTo($location['region']),
                    fn (Builder $query) => $query->whereNull('region_id'))
                ->select([...self::BRANCH_FIELDS, 'country_id', 'region_id']),
            default => throw new \LogicException('A geographic kind is required.'),
        };

        return $branches->orderBy('discovery_sort_order')->orderBy('search_name')->orderBy('id');
    }

    /**
     * @param  array{country: ?Country, region: ?Region, city: ?City}  $location
     * @param  Builder<Country|Region|City>  $native
     * @param  array<int,int>  $totals
     * @return list<Country|Region|City>
     */
    public function allLocations(JobDiscoveryKind $kind, array $location, Builder $native, array $totals): array
    {
        $items = $this->directory($kind, $location)->get();
        $counts = $native->get()->pluck('jobs_count', 'id');
        foreach ($items as $item) {
            $count = ($totals[$item->id] ?? 0) + ($counts[$item->id] ?? 0);
            $item->setAttribute('jobs_count', $count ?: null);
        }

        return $items->sortByDesc('jobs_count')->values()->all();
    }

    /**
     * The external list is bounded by the municipality map. Prefix these matches to
     * the directory without loading thousands of settlements or repeating an entry.
     *
     * @param  array{country: ?Country, region: ?Region, city: ?City}  $location
     * @param  array<int,int>  $totals
     * @return LengthAwarePaginator<int,Country|Region|City>
     */
    public function withMunicipalities(JobDiscoveryKind $kind, array $location, Builder $native, array $totals, int $page, int $size): LengthAwarePaginator
    {
        $directory = $this->directory($kind, $location);
        $ids = array_keys($totals);
        $offset = ($page - 1) * $size;
        $matches = (clone $directory)->whereKey($ids)->get()->sortByDesc(
            static fn ($entry): int => $totals[$entry->id]
        )->values();
        /** @var \Illuminate\Support\Collection<int,Country|Region|City> $items */
        $items = $matches->slice($offset, $size)->values();
        $remaining = $directory->whereKeyNot($ids);
        $total = $matches->count() + $remaining->count();
        if ($items->count() < $size && $offset < $total) {
            $more = $remaining->offset(max(0, $offset - $matches->count()))->limit($size - $items->count())->get();
            $items = $items->concat($more);
        }
        if ($items->isNotEmpty()) {
            $counts = $native->whereKey($items->pluck('id')->all())->get()->pluck('jobs_count', 'id');
            foreach ($items as $item) {
                $count = ($totals[$item->id] ?? 0) + ($counts[$item->id] ?? 0);
                $item->setAttribute('jobs_count', $count ?: null);
            }
        }

        return new LengthAwarePaginator($items, $total, $size, $page);
    }

    /**
     * Only local addresses need the correlated discoveryJobs count. Carry the
     * local leaders and all external totals forward, including mixed cities
     * below the local cutoff, then load full details for the combined page.
     *
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filter
     * @param  array<int,int>  $totals
     * @return Collection<int, City>
     */
    public function popularCities(\Closure $filter, array $totals = [], int $size = 8): Collection
    {
        $localIds = JobFormDetails::query()->whereNotNull('data->location->city_id')
            ->whereHas('job', $filter)->select('data->location->city_id');
        $legacy = $filter(JobListing::query())->whereNotNull('city')->whereNotNull('country')
            ->whereDoesntHave('jobFormDetails', static fn (Builder $form) => $form->whereNotNull('data->location->country'));
        if ($legacy->exists()) {
            // Narrow text lookups by country before resolving namesakes in discoveryJobs.
            $countries = (clone $legacy)->select('country');
            $countryIds = Country::query()->select('id')->whereIn('code', clone $countries)
                ->orWhereIn('name', clone $countries)->orWhereIn('native_name', $countries);
            $localIds->unionAll(City::query()->select('id')->where('is_active', true)
                ->whereIn('country_id', $countryIds)->whereIn('name', $legacy->select('city')));
        }
        $available = $this->locations->available('city');
        $local = (clone $available)->select('id')->whereIn('id', $localIds)
            ->withCount(['discoveryJobs as jobs_count' => $filter])
            ->orderByDesc('jobs_count')->orderBy('id')->cursor();

        $ranking = [];
        foreach ($local as $city) {
            $count = (int) $city->getAttribute('jobs_count');
            if ($count === 0 || (! $totals && count($ranking) >= $size)) {
                break;
            }
            if (count($ranking) < $size) {
                $ranking[$city->id] = $count + ($totals[$city->id] ?? 0);
                unset($totals[$city->id]);
            } elseif (isset($totals[$city->id])) {
                $totals[$city->id] += $count;
            }
        }

        // A stable sort preserves the original tie order: local leaders first,
        // followed by the remaining visible external candidates in ID order.
        if ($totals) {
            $visible = (clone $available)->whereKey(array_keys($totals))->orderBy('id')->pluck('id');
            foreach ($visible as $id) {
                $ranking[$id] = $totals[$id];
            }
        }
        arsort($ranking, SORT_NUMERIC);
        $page = array_slice($ranking, 0, $size, true);
        $positions = array_flip(array_keys($page));

        return $available->whereKey(array_keys($page))->select([...self::BRANCH_FIELDS, 'region_id', 'country_id'])
            ->withAggregate('country as country_code', 'code')->get()
            ->each(static fn (City $city) => $city->setAttribute('jobs_count', $page[$city->id]))
            ->sortBy(static fn (City $city): int => $positions[$city->id])->values();
    }

    /** @return Builder<Country> */
    public function countries(bool $indexableOnly = false): Builder
    {
        $filter = fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, $indexableOnly);
        $structured = JobFormDetails::query()->whereHas('job', $filter)
            ->whereNotNull('data->location->country')->select('data->location->country');
        $legacy = $filter(JobListing::query())->whereDoesntHave('jobFormDetails',
            fn (Builder $form) => $form->whereNotNull('data->location->country'))->select('country');

        return Country::query()->where('is_active', true)->select([...self::BRANCH_FIELDS, 'code'])
            ->where(fn (Builder $countries) => $countries->whereIn('code', $structured)
                ->orWhereIn('code', clone $legacy)->orWhereIn('name', clone $legacy)->orWhereIn('native_name', $legacy))
            ->withCount(['discoveryJobs as jobs_count' => $filter]);
    }

    /**
     * @param  array{country: Country, region: ?Region, city: ?City}  $location
     * @return Builder<Region>|Builder<City>
     */
    public function branches(JobDiscoveryKind $kind, array $location, bool $allCities = false, bool $indexableOnly = false): Builder
    {
        $country = $location['country'];
        $region = $location['region'];
        if ($kind === JobDiscoveryKind::Regions) {
            // Both the branch subquery and the through relationship already have the form row in scope.
            $structuredCountry = (new JobFormDetails)->qualifyColumn('data->location->country');
            $filter = fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, $indexableOnly)
                ->where(fn (Builder $address) => $address->where($structuredCountry, $country->code)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull($structuredCountry)
                        ->whereIn($jobs->getModel()->qualifyColumn('country'), [$country->code, $country->name, $country->native_name])));
            $structured = JobFormDetails::query()->whereHas('job', $filter)->select('data->location->region_id');

            return Region::query()->whereBelongsTo($country)->where('is_active', true)
                ->whereRelation('country', 'is_active', true)
                ->select([...self::BRANCH_FIELDS, 'country_id', 'code'])
                ->whereIn('id', $structured)
                ->withCount(['discoveryJobs as jobs_count' => $filter]);
        }

        $filter = fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, $indexableOnly);
        $legacy = LocationFilters::legacyJobs($filter(JobListing::query()), $country);
        $structured = JobFormDetails::query()->whereHas('job', $filter)
            ->where(function (Builder $form) use ($country, $region, $legacy): void {
                $form->where('data->location->country', $country->code);
                if ($region === null) {
                    $form->orWhereIn('job_id', (clone $legacy)->select('id'));
                } else {
                    $form->whereIn('data->location->region_id', [$region->id, (string) $region->id]);
                }
            })->select('data->location->city_id');
        $cities = City::query()->whereBelongsTo($country)->where('is_active', true)
            ->whereRelation('country', 'is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('region_id')->orWhereRelation('region', 'is_active', true))
            ->when($region !== null, fn (Builder $query) => $query->whereBelongsTo($region))
            ->when(! $allCities && $region === null, fn (Builder $query) => $query->whereNull('region_id'));

        $relation = $region === null ? 'discoveryJobs' : 'regionalDiscoveryJobs';

        return $cities->select([...self::BRANCH_FIELDS, 'country_id', 'region_id'])
            ->where(fn (Builder $query) => $query->whereIn('id', $structured)
                ->orWhere(fn (Builder $city) => $city->whereIn('name', $legacy->whereNotNull('city')->select('city'))
                    ->where(fn (Builder $names) => $names->whereNull('region_id')
                        ->orWhere(fn (Builder $regional) => $regional->withoutDiscoveryNamesakes()))))
            ->withCount([$relation.' as jobs_count' => $filter]);
    }
}
