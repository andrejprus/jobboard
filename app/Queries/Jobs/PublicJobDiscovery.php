<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Geography\LocationFilters;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final readonly class PublicJobDiscovery
{
    private const PAGE_SIZE = 24;

    public function __construct(
        private JobDiscoveryGeography $geography,
        private JobDiscoveryTaxonomy $taxonomy,
        private JobQuery $jobs,
    ) {}

    /**
     * @return array{list<array{kind: JobDiscoveryKind, entry: object}>, array<string, int|string>, array}
     */
    public function context(JobDiscoveryKind $kind, ?int $id): array
    {
        $geographic = $kind->belongsToGeography();
        if ($id === null) {
            abort_unless(in_array($kind, [JobDiscoveryKind::Categories, JobDiscoveryKind::Countries], true), 404);
        }

        $hierarchy = $id === null ? [] : ($geographic ? $this->geography->hierarchy($kind, $id) : $this->taxonomy->hierarchy($kind, $id));
        $filters = [];
        foreach ($hierarchy as $node) {
            $filter = $node['kind']->filter();
            $filters[$filter] = $node['kind'] === JobDiscoveryKind::Countries
                ? strtoupper($node['entry']->code)
                : (int) $node['entry']->id;
        }
        $location = LocationFilters::resolve($filters, fail: false);
        abort_if($location['errors'] !== [], 404);

        return [$hierarchy, $filters, $location];
    }

    public function page(JobDiscoveryKind $kind, array $context, int $page, bool $indexableOnly = false): array
    {
        [$hierarchy, $filters, $location] = $context;
        $branches = $this->branches($kind, $hierarchy, $filters, $location, $indexableOnly);
        $children = $branches
            ?->orderByDesc('jobs_count')
            ->orderBy('discovery_sort_order')
            ->orderBy($branches->getModel()->getQualifiedKeyName())
            ->paginate(self::PAGE_SIZE, page: $page);
        $filterJobs = fn (Builder $jobs): Builder => $this->available($jobs, $filters, $location, $indexableOnly);
        $detail = $hierarchy !== [];
        $geographic = $kind->belongsToGeography();
        $country = $kind === JobDiscoveryKind::Countries && $detail;
        $rootKind = $geographic ? JobDiscoveryKind::Countries : JobDiscoveryKind::Categories;
        $childrenKind = $detail ? $this->childKind($kind, $location) : $kind;
        $directoryOnly = $geographic && $childrenKind !== null && $children?->total() === 0;
        if ($directoryOnly) {
            $children = $this->geography->directory($childrenKind, $location)->paginate(self::PAGE_SIZE, page: $page);
        }

        return [
            'kind' => $kind,
            'root' => $rootKind,
            'hierarchy' => $hierarchy,
            'filters' => $filters,
            'children_kind' => $childrenKind,
            'directory_only' => $directoryOnly,
            'children' => $children?->items() ?? [],
            'page' => $page,
            'last_page' => $children?->lastPage() ?? 1,
            'jobs_count' => $detail ? $filterJobs(JobListing::query())->count() : null,
            'latest_jobs' => $detail ? $this->jobs->latestPublic($filters, $location, $indexableOnly) : [],
            'cities' => $country && $childrenKind === JobDiscoveryKind::Regions ? $this->geography->branches(JobDiscoveryKind::Cities, $location, allCities: true, indexableOnly: $indexableOnly)
                ->orderByDesc('jobs_count')->orderBy('id')->limit(8)->get() : [],
            'categories' => $detail && $geographic ? $this->categories($filterJobs) : [],
            'companies' => $detail && $geographic ? $this->companies($filterJobs) : [],
            'skills' => $detail && ! $geographic ? $this->skills($filterJobs) : [],
        ];
    }

    /**
     * Reuse the published directory tree without fetching the job cards for each branch.
     *
     * @return iterable<array{kind: JobDiscoveryKind, id: int}>
     */
    public function sitemapChildren(JobDiscoveryKind $kind, array $context): iterable
    {
        [$hierarchy, $filters, $location] = $context;
        $branches = $this->branches($kind, $hierarchy, $filters, $location, indexableOnly: true);
        if ($branches === null) {
            return;
        }
        $childKind = $hierarchy === [] ? $kind : $this->childKind($kind, $location);
        $model = $branches->getModel();
        $key = $model->getQualifiedKeyName();
        $columns = $model instanceof ReferenceEntry ? [$key, $model->qualifyColumn('kind')] : [$key];
        foreach ($branches->select($columns)->orderBy($key)->cursor() as $entry) {
            yield ['kind' => isset($entry->kind) ? JobDiscoveryKind::from($entry->kind) : $childKind, 'id' => (int) $entry->getKey()];
        }
    }

    private function branches(JobDiscoveryKind $kind, array $hierarchy, array $filters, array $location, bool $indexableOnly): ?Builder
    {
        if ($hierarchy === []) {
            return $kind === JobDiscoveryKind::Countries
                ? $this->geography->countries($indexableOnly)
                : $this->taxonomy->categories($indexableOnly);
        }

        $child = $this->childKind($kind, $location);
        if ($child === null) {
            return null;
        }
        if ($kind->belongsToGeography()) {
            return $this->geography->branches($child, $location, indexableOnly: $indexableOnly);
        }
        $entry = end($hierarchy)['entry'];
        $parent = $entry instanceof Category ? $entry->referenceEntry?->id : $entry->id;

        if ($parent === null) {
            return null;
        }

        return $kind === JobDiscoveryKind::Categories
            ? $this->taxonomy->categoryBranches((int) $parent, $filters, $indexableOnly)
            : $this->taxonomy->branches($child, (int) $parent, $filters, $indexableOnly);
    }

    private function childKind(JobDiscoveryKind $kind, array $location): ?JobDiscoveryKind
    {
        return $kind === JobDiscoveryKind::Countries && $location['country']?->allows_direct_cities
            ? JobDiscoveryKind::Cities
            : $kind->childKind();
    }

    /**
     * @param  Builder<JobListing>  $jobs
     * @return Builder<JobListing>
     */
    private function available(Builder $jobs, array $filters, array $location, bool $indexableOnly): Builder
    {
        return JobSearchFilters::apply($jobs->availableForDiscovery($indexableOnly), $filters, $location);
    }

    /**
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filter
     * @return Collection<int, Category>
     */
    private function categories(\Closure $filter): Collection
    {
        return Category::query()->select(['id', 'name'])->visibleForDiscovery()
            ->with(['referenceEntry:id,kind,native_id,labels,icon_code,default_icon_code', 'coverImage.asset'])
            ->whereHas('jobs', $filter)->withCount(['jobs' => $filter])
            ->orderByDesc('jobs_count')->orderBy('id')->limit(8)->get();
    }

    /**
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filter
     * @return Collection<int, Company>
     */
    private function companies(\Closure $filter): Collection
    {
        return Company::query()->select(['id', 'name', 'slug', 'logo', 'verified_at'])
            ->whereHas('jobs', $filter)->withCount(['jobs' => $filter])
            ->orderByDesc('jobs_count')->orderBy('id')->limit(8)->get();
    }

    /**
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filter
     * @return Collection<int, Skill>
     */
    private function skills(\Closure $filter): Collection
    {
        $job = new JobListing;
        $available = $filter($job->newQuery())->select($job->getQualifiedKeyName());
        $matching = fn (Builder $jobs): Builder => $jobs->whereIn($job->getQualifiedKeyName(), $available);

        return Skill::query()->select(['id', 'name'])->visibleForDiscovery()
            ->with('referenceEntry:id,kind,native_id,labels')
            ->whereHas('jobs', $matching)->withCount(['jobs' => $matching])
            ->orderByDesc('jobs_count')->orderBy('id')->limit(8)->get();
    }
}
