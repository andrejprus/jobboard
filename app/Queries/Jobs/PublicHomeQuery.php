<?php

namespace App\Queries\Jobs;

use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Localization\ManagedLocale;
use App\Queries\Companies\CompanyCatalog;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;

final readonly class PublicHomeQuery
{
    public function __construct(private JobQuery $jobs, private CompanyCatalog $companies, private UztSearch $external) {}

    public function read(string $locale, bool $indexableOnly = false): array
    {
        $available = JobListing::query()->availableForDiscovery($indexableOnly);
        $fallback = ManagedLocale::query()->where('is_default', true)->value('code');
        $countJobs = fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, $indexableOnly);
        $categories = Category::query()->select(['id', 'name'])->visibleForDiscovery()
            ->with('referenceEntry:id,kind,native_id,labels,icon_code,default_icon_code')
            ->whereHas('listedJobs', $countJobs)->withCount(['listedJobs as jobs_count' => $countJobs])
            ->orderByDesc('jobs_count')->orderBy('id')->limit(6)->get()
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
            ->orderByDesc('jobs_count')->orderBy('city')->orderBy('country')->limit(8)->get();

        $external = $this->external->page([], 1, 3);

        return [
            'uzt' => $external,
            'total_jobs' => (clone $available)->count() + ($external?->total() ?? 0),
            'total_hiring_companies' => (clone $available)->distinct()->count('company_id'),
            'latest_jobs' => $this->jobs->latestPublic(indexableOnly: $indexableOnly),
            'categories' => $categories,
            'companies' => $this->companies->hiring($indexableOnly),
            'cities' => $cities,
        ];
    }
}
