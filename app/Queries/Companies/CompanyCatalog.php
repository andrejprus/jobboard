<?php

namespace App\Queries\Companies;

use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Services\Companies\CompanyMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class CompanyCatalog
{
    public function paginate(int $page, ?string $search = null, ?int $id = null): LengthAwarePaginator
    {
        $companies = $this->visibleCompanies()->when($id !== null, fn (Builder $query) => $query->whereKey($id));
        if (filled($search)) {
            BooleanSearch::whereContains($companies, 'companies.name', $search);
        }

        return $companies->paginate(15, page: $page);
    }

    public function hiring(): Collection
    {
        return $this->visibleCompanies()->whereHas('jobs', fn (Builder $jobs) => $jobs->available())
            ->reorder()->orderByDesc('jobs_count')->orderBy('name')->orderBy('id')->limit(4)->get();
    }

    public function details(string $slug, int $page): array
    {
        $company = Company::with(['publicProfile' => fn ($profile) => $profile
            ->leftJoin('reference_entries as industry', fn ($join) => $join
                ->on('industry.id', '=', 'company_profiles.industry_id')->where('industry.kind', 'industries'))
            ->select('company_profiles.*', 'industry.name as industry_name', 'industry.labels as industry_labels')])
            ->where('slug', $slug)->firstOrFail();
        $jobs = $company->jobs()->available()->withCardDetails()->with(['category', 'jobType'])->latest()->orderByDesc('id')
            ->paginate(10, page: $page);
        $jobs->getCollection()->each(fn (JobListing $job) => $job->setRelation('company', $company));
        $company->setRelation('jobs', $jobs->getCollection())->setAttribute('jobs_count', $jobs->total());

        return [$company, $jobs];
    }

    public function publishedMedia(Company $company, string $file): string
    {
        $profile = $company->publicProfile()->firstOrFail(['company_id', 'cover_url', 'media']);
        abort_unless(CompanyMedia::isAttached($company, $profile, $file), 404);

        return CompanyMedia::path($company->id, $file);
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
            ->with(['jobs' => fn ($q) => $q->available()->with(['category', 'jobType'])->latest()])
            ->firstOrFail();
    }
}
