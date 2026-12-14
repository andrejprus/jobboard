<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobDiscoveryKind;
use App\Enums\Jobs\JobWorkMode;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Localization\ManagedLocale;
use App\Queries\Companies\CompanyCatalog;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;

final readonly class PublicHomeQuery
{
    private const DIRECTORY_SIZE = 10;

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
        $occupations = $this->counts->occupations();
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

        $places = $this->counts->places(JobDiscoveryKind::Cities);
        if ($places) {
            $linked = $this->geography->popularCities($countJobs, $places, self::DIRECTORY_SIZE)
                ->map(static fn ($city) => ['name' => $city->name, 'country' => $city->getAttribute('country_code'),
                    'city_id' => $city->id, 'region_id' => $city->region_id, 'jobs_count' => $city->getAttribute('jobs_count')]);
            $known = $linked->map(static fn ($city) => $city['country'].'|'.$city['name'])->flip();
            $cities = $linked->concat($cities->reject(static fn ($city) => $known->has($city->country.'|'.$city->getAttribute('name'))))
                ->sortByDesc('jobs_count')->take(self::DIRECTORY_SIZE)->values();
        }
        $partners = $this->partners->page([], 1, 3);
        $external = $this->external->page([], 1, 3);

        return [
            'uzt' => $external,
            'partners' => $partners,
            'total_jobs' => $localTotal + ($external?->total() ?? 0) + ($partners?->total() ?? 0),
            'quick_counts' => $this->quickCounts($localTotal ? $available : null, (bool) $partners?->total(), (bool) $external?->total()),
            'popular_professions' => $professions,
            'total_hiring_companies' => (clone $available)->distinct()->count('company_id'),
            'latest_jobs' => $this->jobs->latestPublic(indexableOnly: $indexableOnly),
            'categories' => $categories,
            'companies' => $this->companies->hiring($indexableOnly),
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
     * Reuse the search predicates and skip sources with no available vacancies.
     *
     * @param  Builder<JobListing>|null  $local
     * @return array{today:int,week:int,salary:int,remote:int}
     */
    private function quickCounts(?Builder $local, bool $hasPartners, bool $hasUzt): array
    {
        $location = ['country' => null, 'region' => null, 'city' => null];
        $counts = [];
        foreach ([
            'today' => ['published_within' => JobDateFilter::Day->value],
            'week' => ['published_within' => JobDateFilter::Week->value],
            'salary' => ['has_salary' => true],
            'remote' => ['work_mode' => JobWorkMode::Remote->value],
        ] as $key => $filters) {
            $counts[$key] = ($local ? JobSearchFilters::apply(clone $local, $filters, $location)->count() : 0)
                + ($hasPartners ? $this->partners->query($filters)?->count() ?? 0 : 0)
                + ($hasUzt ? $this->external->query($filters)?->count() ?? 0 : 0);
        }

        return $counts;
    }
}
