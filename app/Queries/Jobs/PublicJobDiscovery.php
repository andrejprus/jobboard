<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Geography\LocationFilters;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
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
        private UztSearch $external,
        private ExternalVacancyCounts $counts,
        private PartnerSearch $partners,
    ) {}

    /**
     * @return array{list<array{kind: JobDiscoveryKind, entry: object}>, array<string, int|string>, array, array<int,list<string>>|null}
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
        $exactProfessions = null;
        if ($kind === JobDiscoveryKind::Professions) {
            $role = end($hierarchy)['entry'];
            if ($role->standard_profession || $role->standard_branch) {
                $filters = ['profession_id' => (int) $role->id];
                $exactProfessions = [(int) $role->id => []];
            }
        }
        $location = LocationFilters::resolve($filters, fail: false);
        abort_if($location['errors'] !== [], 404);

        return [$hierarchy, $filters, $location, $exactProfessions];
    }

    public function page(JobDiscoveryKind $kind, array $context, int $page, bool $indexableOnly = false, bool $directory = false): array
    {
        [$hierarchy, $filters, $location, $exactProfessions] = $context;
        $filterJobs = fn (Builder $jobs): Builder => $this->available($jobs, $filters, $location, $indexableOnly, $exactProfessions);
        $detail = $hierarchy !== [];
        $geographic = $kind->belongsToGeography();
        $country = $kind === JobDiscoveryKind::Countries && $detail;
        $rootKind = $geographic ? JobDiscoveryKind::Countries : JobDiscoveryKind::Categories;
        $childrenKind = $detail ? $this->childKind($kind, $location, $hierarchy) : $kind;
        $external = $detail ? $this->external->page($filters, 1, 6) : null;
        $partners = $detail ? $this->partners->page($filters, 1, 6) : null;
        $occupations = ! $geographic || ($detail && ($external?->total() || $partners?->total()))
            ? $this->counts->occupations($filters) : [];
        $totals = $geographic && $childrenKind ? $this->counts->places($childrenKind, $filters) : [];
        $roles = $geographic ? [] : match ($childrenKind) {
            JobDiscoveryKind::Categories => $occupations['categories'],
            JobDiscoveryKind::Subcategories => $occupations['subcategories'] + $occupations['professions'],
            JobDiscoveryKind::Professions => $occupations['professions'],
            default => [],
        };
        $branches = $this->branches($kind, $hierarchy, $filters, $location, $indexableOnly, array_keys($roles));
        if ($branches !== null && ! $geographic) {
            JobDiscoveryTaxonomy::localizedOrder($branches, app()->getLocale());
        }
        $fullDirectory = $directory && $childrenKind && $branches && ($kind === JobDiscoveryKind::Regions || ($kind === JobDiscoveryKind::Countries && ! $detail));
        if ($fullDirectory) {
            $items = $this->geography->allLocations($childrenKind, $location, $branches, $totals);
            $directoryOnly = ! array_any($items, static fn ($node) => $node->getAttribute('jobs_count') > 0);
            $children = $page === 1 ? $items : [];
            $lastPage = 1;
        } else {
            $paginator = $totals && $branches
                ? $this->geography->withMunicipalities($childrenKind, $location, $branches, $totals, $page, self::PAGE_SIZE)
                : $branches?->orderByDesc('jobs_count')
                    ->orderBy('discovery_sort_order')
                    ->orderBy($branches->getModel()->getQualifiedKeyName())
                    ->paginate(self::PAGE_SIZE, page: $page);
            $directoryOnly = $geographic && $childrenKind !== null && $paginator?->total() === 0;
            if ($directoryOnly) {
                $paginator = $this->geography->directory($childrenKind, $location)->paginate(self::PAGE_SIZE, page: $page);
            }
            $children = $paginator?->items() ?? [];
            $lastPage = $paginator?->lastPage() ?? 1;
            foreach ($children as $entry) {
                if (isset($roles[$entry->getKey()])) {
                    $entry->setAttribute('jobs_count', $entry->getAttribute('jobs_count') + $roles[$entry->getKey()]);
                }
            }
        }

        return [
            'kind' => $kind,
            'root' => $rootKind,
            'hierarchy' => $hierarchy,
            'filters' => $filters,
            'children_kind' => $childrenKind,
            'directory_only' => $directoryOnly,
            'children' => $children,
            'page' => $page,
            'last_page' => $lastPage,
            'jobs_count' => $detail ? $filterJobs(JobListing::query())->count() + ($external?->total() ?? 0) + ($partners?->total() ?? 0) : null,
            'partners' => $partners,
            'uzt' => $external,
            'latest_jobs' => $detail ? $this->jobs->latestPublic($filters, $location, $indexableOnly, $exactProfessions) : [],
            'cities' => $detail && (! $geographic || ($country && $childrenKind === JobDiscoveryKind::Regions))
                ? $this->geography->popularCities($filterJobs, $this->counts->places(JobDiscoveryKind::Cities, $filters)) : [],
            'popular_professions' => $detail && ($kind === JobDiscoveryKind::Categories
                || ($kind === JobDiscoveryKind::Subcategories && $childrenKind === null))
                ? $this->popularProfessions($filterJobs, $occupations['professions'] ?? []) : [],
            'categories' => $detail && $geographic ? $this->categories($filterJobs, $occupations['categories'] ?? []) : [],
            'companies' => $detail ? $this->companies($filterJobs) : [],
            'skills' => $detail && ! $geographic ? $this->skills($filterJobs) : [],
        ];
    }

    /**
     * Reuse the published directory tree without fetching the job cards for each branch.
     *
     * @return iterable<array{kind: JobDiscoveryKind, id: int}>
     */
    public function sitemapNodes(JobDiscoveryKind $kind, ?int $id): iterable
    {
        if ($kind === JobDiscoveryKind::Categories) {
            yield from $this->taxonomy->sitemapNodes();

            return;
        }
        [$hierarchy, $filters, $location] = $this->context($kind, $id);
        $branches = $this->branches($kind, $hierarchy, $filters, $location, indexableOnly: true);
        if ($branches === null) {
            return;
        }
        $childKind = $hierarchy === [] ? $kind : $this->childKind($kind, $location, $hierarchy);
        $key = $branches->getModel()->getQualifiedKeyName();
        foreach ($branches->select($key)->orderBy($key)->cursor() as $entry) {
            yield ['kind' => $childKind, 'id' => (int) $entry->getKey()];
        }
    }

    private function branches(JobDiscoveryKind $kind, array $hierarchy, array $filters, array $location, bool $indexableOnly, array $externalIds = []): ?Builder
    {
        if ($hierarchy === []) {
            return $kind === JobDiscoveryKind::Countries
                ? $this->geography->countries($indexableOnly)
                : $this->taxonomy->categories($indexableOnly, $externalIds);
        }

        $child = $this->childKind($kind, $location, $hierarchy);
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
            ? $this->taxonomy->categoryBranches((int) $parent, $filters, $indexableOnly, $externalIds)
            : $this->taxonomy->branches($child, (int) $parent, $filters, $indexableOnly, $externalIds);
    }

    private function childKind(JobDiscoveryKind $kind, array $location, array $hierarchy): ?JobDiscoveryKind
    {
        if ($kind === JobDiscoveryKind::Subcategories && end($hierarchy)['entry']->lpk) {
            return null;
        }

        return $kind === JobDiscoveryKind::Countries && $location['country']?->allows_direct_cities
            ? JobDiscoveryKind::Cities
            : $kind->childKind();
    }

    /**
     * @param  Builder<JobListing>  $jobs
     * @param  array<int,list<string>>|null  $professions
     * @return Builder<JobListing>
     */
    private function available(Builder $jobs, array $filters, array $location, bool $indexableOnly, ?array $professions): Builder
    {
        return JobSearchFilters::apply($jobs->availableForDiscovery($indexableOnly), $filters, $location, $professions);
    }

    /**
     * Return a bounded set of search shortcuts, independent of the two navigation levels.
     *
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filter
     * @return Collection<int, ReferenceEntry>
     */
    public function popularProfessions(\Closure $filter, array $totals, int $size = 8): Collection
    {
        $listing = new JobListing;
        $matches = $filter($listing->newQuery())->select($listing->getQualifiedKeyName());
        $assigned = JobFormDetails::query()->whereNotNull('profession_id')
            ->whereIn('job_id', clone $matches)->select('profession_id');

        $query = ReferenceEntry::query()->where('kind', JobDiscoveryKind::Professions)->where('active', true)
            ->where(static fn (Builder $entries) => $entries->whereIn('id', $assigned)->orWhereIn('id', array_keys($totals)))->withoutInactiveAncestors()->select(['id', 'name', 'labels'])
            ->withCount(['professionJobs as jobs_count' => static fn (Builder $jobs) => $jobs
                ->whereIn($listing->getQualifiedKeyName(), $matches)]);

        return ExternalVacancyCounts::top($query, $totals, $size);
    }

    /**
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filter
     * @return Collection<int, Category>
     */
    private function categories(\Closure $filter, array $totals): Collection
    {
        $categories = Category::query()->select(['id', 'name'])->visibleForDiscovery()
            ->with(['referenceEntry:id,kind,native_id,labels,icon_code,default_icon_code', 'coverImage.asset'])
            ->where(static fn (Builder $entries) => $entries->whereHas('listedJobs', $filter)->orWhereIn('id', array_keys($totals)))->withCount(['listedJobs as jobs_count' => $filter]);
        JobDiscoveryTaxonomy::localizedOrder($categories, app()->getLocale());

        return ExternalVacancyCounts::ranked($categories->orderBy('id')->get(), $totals);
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
