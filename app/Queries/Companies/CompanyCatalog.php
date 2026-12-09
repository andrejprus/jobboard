<?php

namespace App\Queries\Companies;

use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class CompanyCatalog
{
    public function paginate(int $page): LengthAwarePaginator
    {
        return $this->visibleCompanies()->paginate(15, page: $page);
    }

    public function details(string $slug, int $page): array
    {
        $company = Company::with('publicProfile')->where('slug', $slug)->firstOrFail();
        $jobs = $company->jobs()->available()->with(['category', 'jobType'])->latest()->orderByDesc('id')
            ->paginate(10, page: $page);
        $jobs->getCollection()->each(fn (JobListing $job) => $job->setRelation('company', $company));
        $company->setRelation('jobs', $jobs->getCollection())->setAttribute('jobs_count', $jobs->total());

        return [$company, $jobs];
    }

    public function search(?string $search, array $ids): Collection
    {
        $query = Company::query();
        if (filled($search)) {
            BooleanSearch::whereContains($query, 'companies.name', $search);
        } else {
            $query->whereKey($ids);
        }

        return $query->orderBy('name')->limit(200)->get(['id', 'name']);
    }

    private function visibleCompanies(): Builder
    {
        return Company::query()->withCount(['jobs' => fn (Builder $q) => $q->available()])->orderBy('name')->orderBy('id');
    }

    public function legacyDetails(string $slug): Company
    {
        return Company::with('publicProfile')->where('slug', $slug)
            ->with(['jobs' => fn ($q) => $q->available()->with(['company', 'category', 'jobType'])->latest()])
            ->firstOrFail();
    }
}
