<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobDiscoveryKind;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\PartnerFeed;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Models\Localization\ManagedLocale;
use App\Models\Settings\PlatformSetting;
use App\Queries\Companies\CompanyCatalog;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class PublicHomeQuery
{
    private const DIRECTORY_SIZE = 10;

    private const EXTERNAL_TOTALS = 'jobs:home:external:v1';

    public function __construct(
        private JobQuery $jobs,
        private CompanyCatalog $companies,
        private UztSearch $external,
        private PartnerSearch $partners,
        private ExternalVacancyCounts $counts,
        private JobDiscoveryGeography $geography,
        private PublicJobDiscovery $discovery,
    ) {}

    public function read(string $locale, bool $indexableOnly = false): array
    {
        $available = JobListing::query()->availableForDiscovery($indexableOnly);
        $localTotal = (clone $available)->count();
        $fallback = ManagedLocale::query()->where('is_default', true)->value('code');
        $countJobs = fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, $indexableOnly);
        $partners = $this->partners->page([], 1, 3);
        $external = $this->external->page([], 1, 3);
        $summary = $this->externalTotals($partners?->total() ?? 0, $external?->total() ?? 0);
        $occupations = $summary['occupations'];
        $totals = $occupations['categories'];
        $professions = [];
        if ($localTotal > 0 || $occupations['professions']) {
            $roles = $this->discovery->popularProfessions($countJobs, $occupations['professions'], size: self::DIRECTORY_SIZE);
            $legacy = $localTotal > 0 ? $this->legacyCounts($available, $roles->modelKeys()) : [];
            $professions = $roles->map(static fn (ReferenceEntry $profession): array => [
                'id' => (int) $profession->id,
                'name' => ReferenceCatalog::label($profession, $locale, $fallback),
                'jobs_count' => (int) $profession->getAttribute('jobs_count') + ($legacy[$profession->id] ?? 0),
            ])->sortByDesc('jobs_count')->values()->all();
        }
        $query = Category::query()->select(['id', 'name'])->visibleForDiscovery()
            ->with('referenceEntry:id,kind,native_id,labels,icon_code,default_icon_code')
            ->where(static fn (Builder $rows) => $rows->whereHas('listedJobs', $countJobs)->orWhereIn('id', array_keys($totals)))
            ->withCount(['listedJobs as jobs_count' => $countJobs]);
        $categories = ExternalVacancyCounts::top($query, $totals, self::DIRECTORY_SIZE)
            ->map(static function (Category $category) use ($locale, $fallback): array {
                $reference = $category->getRelation('referenceEntry') ?? $category;

                return [
                    'id' => (int) $category->id,
                    'name' => ReferenceCatalog::label($reference, $locale, $fallback, fallbackName: $category->name),
                    'jobs_count' => (int) $category->jobs_count,
                    'icon' => ReferenceCatalog::icon($reference, 'categories'),
                ];
            });

        $index = new OccupationIndex;
        $categories = $categories->sortBy(static fn (array $row): array => [$index->key($row['name'], $locale), $row['id']])->values();
        $listing = new JobListing;
        $sameLocation = fn (Builder $jobs): Builder => $countJobs($jobs)->whereColumn(
            $jobs->getModel()->qualifyColumn('country'), $listing->qualifyColumn('country'),
        );
        $cities = (clone $available)->whereNotNull('city')->where('city', '<>', '')
            ->whereNotNull('country')->where('country', '<>', '')
            ->select('city as name', 'country')->withCount(['jobsInSameCity as jobs_count' => $sameLocation])
            ->whereDoesntHave('jobsInSameCity', fn (Builder $jobs) => $sameLocation($jobs)
                ->whereColumn($jobs->getModel()->getQualifiedKeyName(), '<', $listing->getQualifiedKeyName()))
            ->orderByDesc('jobs_count')->orderBy('city')->orderBy('country')->limit(self::DIRECTORY_SIZE)->get();

        $places = $summary['cities'];
        if ($places) {
            $linked = $this->geography->popularCities($countJobs, $places, self::DIRECTORY_SIZE)
                ->map(static fn ($city) => ['name' => $city->name, 'country' => $city->getAttribute('country_code'),
                    'city_id' => $city->id, 'region_id' => $city->region_id, 'jobs_count' => $city->getAttribute('jobs_count')]);
            $known = $linked->map(static fn ($city) => $city['country'].'|'.$city['name'])->flip();
            $cities = $linked->concat($cities->reject(static fn ($city) => $known->has($city->country.'|'.$city->getAttribute('name'))))
                ->sortByDesc('jobs_count')->take(self::DIRECTORY_SIZE)->values();
        }
        $settings = PlatformSetting::resolved();
        $quick = $summary['quick'];
        if ($localTotal > 0) {
            $location = ['country' => null, 'region' => null, 'city' => null];
            foreach ($this->shortcuts() as $key => $filters) {
                $quick[$key] += JobSearchFilters::apply(clone $available, $filters, $location)->count();
            }
        }

        if (! $settings['ui_search_salary']) {
            $quick['salary'] = 0;
        }

        return [
            'uzt' => $external,
            'partners' => $partners,
            'total_jobs' => $localTotal + ($external?->total() ?? 0) + ($partners?->total() ?? 0),
            'quick_counts' => $quick,
            'popular_professions' => $professions,
            'total_hiring_companies' => (clone $available)->distinct()->count('company_id'),
            'latest_jobs' => $this->jobs->latestPublic(indexableOnly: $indexableOnly),
            'categories' => $settings['ui_home_categories'] ? $categories : collect(),
            'companies' => $settings['ui_home_companies'] ? $this->companies->hiring($indexableOnly) : collect(),
            'cities' => $cities,
        ];
    }

    /**
     * Discovery ranks explicitly assigned roles. Their search links also match
     * older listings without a profession by translated title or specialisation.
     *
     * @param  Builder<JobListing>  $available
     * @param  list<int>  $roleIds
     * @return array<int,int>
     */
    private function legacyCounts(Builder $available, array $roleIds): array
    {
        $legacy = (clone $available)->whereDoesntHave('jobFormDetails',
            static fn (Builder $form) => $form->whereNotNull('profession_id'));
        if ($roleIds === [] || ! $legacy->exists()) {
            return [];
        }

        $titles = JobSearchFilters::professionTitles(ReferenceEntry::query()->whereKey($roleIds));
        $counts = [];
        foreach ($titles as $id => $terms) {
            $matches = clone $legacy;
            JobSearchFilters::matchProfessionTitles($matches, [$id => $terms]);
            $counts[$id] = $matches->count();
        }

        return $counts;
    }

    /**
     * Cache only numeric aggregates from the date-based feeds. The live pages
     * and all local publication, deadline and visibility checks run on every read.
     */
    private function externalTotals(int $partners, int $uzt): array
    {
        if (DB::transactionLevel() > 0 || ! ($partners || $uzt)) {
            return $this->countExternal($partners, $uzt);
        }

        $revision = [
            $partners, $uzt, now(UztVacancy::ZONE)->toDateString(),
            ...array_map(static fn (PartnerFeed $feed) => $feed->today(), PartnerFeed::cases()),
            OccupationIndex::revision(),
        ];
        foreach ([PartnerVacancy::REVISION, UztVacancy::GEOGRAPHY_REVISION, GeographyNames::CACHE_REVISION] as $key) {
            $revision[] = Cache::rememberForever($key, static fn () => (string) Str::uuid());
        }
        $saved = Cache::get(self::EXTERNAL_TOTALS);
        if (($saved['revision'] ?? null) === $revision) {
            return $saved['counts'];
        }

        $counts = $this->countExternal($partners, $uzt);
        Cache::put(self::EXTERNAL_TOTALS, compact('revision', 'counts'), now()->addMinutes(10));

        return $counts;
    }

    private function countExternal(int $partners, int $uzt): array
    {
        $quick = [];
        foreach ($this->shortcuts() as $key => $filters) {
            $quick[$key] = ($partners ? $this->partners->query($filters)?->count() ?? 0 : 0)
                + ($uzt ? $this->external->query($filters)?->count() ?? 0 : 0);
        }

        return [
            'quick' => $quick,
            'occupations' => $this->counts->occupations(),
            'cities' => $this->counts->places(JobDiscoveryKind::Cities),
        ];
    }

    private function shortcuts(): array
    {
        return [
            'today' => ['published_within' => JobDateFilter::Day->value],
            'week' => ['published_within' => JobDateFilter::Week->value],
            'salary' => ['has_salary' => true],
            'remote' => ['work_mode' => JobWorkMode::Remote->value],
        ];
    }
}
