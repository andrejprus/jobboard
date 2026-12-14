<?php

namespace App\Queries\Companies;

use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;

final readonly class CompanyJobDirections
{
    public function __construct(private OccupationIndex $index) {}

    /** @return list<array{id: int, code: ?string, name: string, jobs_count: int}> */
    public function forCompany(Company $company, string $locale): array
    {
        $listing = new JobListing;
        $primary = static fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, false)->where($listing->qualifyColumn('company_id'), $company->getKey());

        return Category::query()->select(['id', 'name'])->visibleForDiscovery()
            ->whereHas('listedJobs', $primary)
            ->withCount(['listedJobs as jobs_count' => $primary])
            ->with('referenceEntry:id,kind,native_id,name,code,labels')
            ->get()->map(static function (Category $item) use ($locale): array {
                $reference = $item->referenceEntry;

                return [
                    'id' => $item->id,
                    'code' => $reference?->code,
                    'name' => $reference ? ReferenceCatalog::label($reference, $locale) : $item->name,
                    'jobs_count' => (int) $item->jobs_count,
                ];
            })->sortBy(fn (array $row) => [$this->index->key($row['name'], $locale), $row['code'], $row['id']])->values()->all();
    }
}
