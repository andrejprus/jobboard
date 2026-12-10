<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Geography\LocationFilters;
use App\Models\Jobs\JobListing;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class JobDiscoveryGeography
{
    public function __construct(private ReferenceCatalog $references) {}

    /** @return list<array{kind: JobDiscoveryKind, entry: object}> */
    public function hierarchy(JobDiscoveryKind $kind, int $id): array
    {
        $entry = DB::query()->fromSub($this->references->entries($kind->value)->reorder(), 'entry')
            ->where('id', $id)->first() ?? abort(404);

        $ancestors = match ($entry->parent_kind) {
            'countries' => $this->hierarchy(JobDiscoveryKind::Countries, (int) $entry->parent_id),
            'regions' => $this->hierarchy(JobDiscoveryKind::Regions, (int) $entry->parent_id),
            default => [],
        };

        return [...$ancestors, ['kind' => $kind, 'entry' => $entry]];
    }

    public function countries(): Builder
    {
        $country = "json_extract(job_form_details.data, '$.location.country')";
        $counts = JobListing::query()->available()->toBase()
            ->leftJoin('job_form_details', 'job_form_details.job_id', '=', 'job_listings.id')
            ->selectRaw("COALESCE({$country}, job_listings.country) AS country, {$country} IS NULL AS legacy, COUNT(*) AS jobs_count")
            ->groupByRaw("COALESCE({$country}, job_listings.country), {$country} IS NULL");
        $entries = $this->references->entries('countries')->reorder();

        return DB::query()->fromSub($entries, 'entry')->join('countries', 'countries.id', '=', 'entry.id')
            ->joinSub($counts, 'counts', fn ($join) => $join
                ->on('counts.country', '=', 'countries.code')
                ->orOn(fn ($legacy) => $legacy->where('counts.legacy', true)
                    ->where(fn ($names) => $names->on('counts.country', '=', 'countries.name')->orOn('counts.country', '=', 'countries.native_name'))))
            ->select('entry.*')->selectRaw('SUM(counts.jobs_count) AS jobs_count')->groupBy('entry.id');
    }

    public function branches(JobDiscoveryKind $kind, array $location, bool $allCities = false): Builder
    {
        $parent = $location['region'] ?? $location['country'];
        $parentKind = $location['region'] === null ? 'countries' : 'regions';
        $field = $kind->filter();
        $available = LocationFilters::jobsAt(JobListing::query()->available(), $location)->toBase();
        $counts = $available->join('job_form_details', 'job_form_details.job_id', '=', 'job_listings.id')
            ->selectRaw("CAST(json_extract(job_form_details.data, '$.location.{$field}') AS INTEGER) AS entry_id, COUNT(*) AS jobs_count")
            ->groupBy('entry_id');
        if ($kind === JobDiscoveryKind::Cities) {
            $counts = $this->withLegacyCityCounts($counts, $location);
        }
        $entries = $this->references->entries($kind->value)->reorder();
        $query = DB::query()->fromSub($entries, 'entry')
            ->joinSub($counts, 'counts', 'counts.entry_id', '=', 'entry.id')
            ->select('entry.*', 'counts.jobs_count');

        return $allCities
            ? $query->join('cities', 'cities.id', '=', 'entry.id')->where('cities.country_id', $parent->id)
            : $query->where('entry.parent_id', $parent->id)->where('entry.parent_kind', $parentKind);
    }

    private function withLegacyCityCounts(Builder $counts, array $location): Builder
    {
        $country = $location['country'];
        $legacy = LocationFilters::legacyJobs(JobListing::query()->available(), $country)->toBase()
            ->whereNotNull('job_listings.city')
            ->selectRaw('job_listings.city AS name, COUNT(*) AS jobs_count')->groupBy('job_listings.city');
        // Check ambiguity after joining the small set of legacy job locations to geographic records.
        $matches = DB::table('cities as matched')->joinSub($legacy, 'legacy', 'legacy.name', '=', 'matched.name')
            ->where('matched.country_id', $country->id)
            ->when($location['region'] !== null, fn (Builder $query) => $query->where('matched.region_id', $location['region']->id))
            ->selectRaw('matched.id AS entry_id, CASE WHEN matched.region_id IS NULL OR NOT EXISTS (
                SELECT 1 FROM cities AS duplicate WHERE duplicate.country_id = matched.country_id
                AND duplicate.search_name = matched.search_name AND duplicate.id <> matched.id
            ) THEN legacy.jobs_count ELSE 0 END AS jobs_count');

        return DB::query()->fromSub($counts->unionAll($matches), 'city_counts')
            ->selectRaw('entry_id, SUM(jobs_count) AS jobs_count')->groupBy('entry_id')->havingRaw('SUM(jobs_count) > 0');
    }
}
