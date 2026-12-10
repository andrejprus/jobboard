<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Geography\LocationFilters;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Query\Builder;

final readonly class PublicJobDiscovery
{
    private const PAGE_SIZE = 24;

    public function __construct(
        private JobDiscoveryGeography $geography,
        private JobDiscoveryTaxonomy $taxonomy,
        private JobQuery $jobs,
    ) {}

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

    public function hasContent(JobDiscoveryKind $kind, array $context): bool
    {
        [$hierarchy, $filters, $location] = $context;

        return $hierarchy === []
            ? $this->branches($kind, $hierarchy, $filters, $location)?->exists() === true
            : $this->available($filters, $location)->exists();
    }

    public function page(JobDiscoveryKind $kind, array $context, int $page): array
    {
        [$hierarchy, $filters, $location] = $context;
        $branches = $this->branches($kind, $hierarchy, $filters, $location);
        $children = $branches?->orderByDesc('jobs_count')->orderBy('entry.sort_order')->orderBy('entry.id')
            ->paginate(self::PAGE_SIZE, page: $page);
        $available = $this->available($filters, $location);
        $detail = $hierarchy !== [];
        $geographic = $kind->belongsToGeography();
        $country = $kind === JobDiscoveryKind::Countries && $detail;
        $rootKind = $geographic ? JobDiscoveryKind::Countries : JobDiscoveryKind::Categories;
        $childrenKind = $detail ? $this->childKind($kind, $location) : $kind;

        return [
            'kind' => $kind,
            'root' => $rootKind,
            'hierarchy' => $hierarchy,
            'filters' => $filters,
            'children_kind' => $childrenKind,
            'children' => $children?->items() ?? [],
            'page' => $page,
            'last_page' => $children?->lastPage() ?? 1,
            'jobs_count' => $detail ? (clone $available)->count() : null,
            'latest_jobs' => $detail ? $this->jobs->latestPublic($filters, $location) : [],
            'cities' => $country && $childrenKind === JobDiscoveryKind::Regions ? $this->geography->branches(JobDiscoveryKind::Cities, $location, allCities: true)
                ->orderByDesc('jobs_count')->orderBy('entry.id')->limit(8)->get() : [],
            'categories' => $detail && $geographic ? $this->categories($available) : [],
            'companies' => $detail && $geographic ? $this->companies($available) : [],
            'skills' => $detail && ! $geographic ? $this->skills($available) : [],
        ];
    }

    private function branches(JobDiscoveryKind $kind, array $hierarchy, array $filters, array $location): ?Builder
    {
        if ($hierarchy === []) {
            return $kind === JobDiscoveryKind::Countries
                ? $this->geography->countries()
                : $this->taxonomy->branches($kind, null, []);
        }

        $child = $this->childKind($kind, $location);
        if ($child === null) {
            return null;
        }
        if ($kind->belongsToGeography()) {
            return $this->geography->branches($child, $location);
        }
        $parent = end($hierarchy)['entry']->registry_id;

        if ($parent === null) {
            return null;
        }

        return $kind === JobDiscoveryKind::Categories
            ? $this->taxonomy->categoryBranches((int) $parent, $filters)
            : $this->taxonomy->branches($child, (int) $parent, $filters);
    }

    private function childKind(JobDiscoveryKind $kind, array $location): ?JobDiscoveryKind
    {
        return $kind === JobDiscoveryKind::Countries && $location['country']?->allows_direct_cities
            ? JobDiscoveryKind::Cities
            : $kind->childKind();
    }

    private function available(array $filters, array $location): Builder
    {
        return JobSearchFilters::apply(JobListing::query()->available(), $filters, $location)->toBase();
    }

    private function categories(Builder $available): iterable
    {
        return (clone $available)->join('categories', 'categories.id', '=', 'job_listings.category_id')
            ->leftJoin('reference_entries as registry', fn ($join) => $join
                ->on('registry.native_id', '=', 'categories.id')->where('registry.kind', 'categories'))
            ->whereRaw('COALESCE(registry.active, 1) = 1')
            ->selectRaw('categories.id, categories.name, registry.labels, COUNT(*) AS jobs_count')
            ->groupBy('categories.id')->orderByDesc('jobs_count')->orderBy('categories.id')->limit(8)->get();
    }

    private function companies(Builder $available): iterable
    {
        return (clone $available)->join('companies', 'companies.id', '=', 'job_listings.company_id')
            ->selectRaw('companies.id, companies.name, companies.slug, companies.logo, companies.verified_at, COUNT(*) AS jobs_count')
            ->groupBy('companies.id')->orderByDesc('jobs_count')->orderBy('companies.id')->limit(8)->get();
    }

    private function skills(Builder $available): iterable
    {
        return (clone $available)->join('job_skill', 'job_skill.job_listing_id', '=', 'job_listings.id')
            ->join('skills', 'skills.id', '=', 'job_skill.skill_id')
            ->leftJoin('reference_entries as registry', fn ($join) => $join
                ->on('registry.native_id', '=', 'skills.id')->where('registry.kind', 'skills'))
            ->whereRaw('COALESCE(registry.active, 1) = 1')
            ->selectRaw('skills.id, skills.name, registry.labels, COUNT(*) AS jobs_count')
            ->groupBy('skills.id')->orderByDesc('jobs_count')->orderBy('skills.id')->limit(8)->get();
    }
}
