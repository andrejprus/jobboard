<?php

namespace App\Queries\Companies;

use App\Data\Companies\PublicCompanyFilters;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Services\Companies\CompanyMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class CompanyCatalog
{
    private const PAGE_SIZE = 15;

    public function paginate(int $page): LengthAwarePaginator
    {
        return $this->visibleCompanies()->paginate(self::PAGE_SIZE, page: $page);
    }

    public function paginateDirectory(int $page, PublicCompanyFilters $filters): LengthAwarePaginator
    {
        $companies = Company::query()
            ->leftJoin('company_profiles as profile', 'profile.company_id', '=', 'companies.id')
            ->leftJoin('reference_entries as industry', fn ($join) => $join
                ->on('industry.id', '=', 'profile.industry_id')->where('industry.kind', 'industries'))
            ->leftJoin('countries as country', 'country.code', '=', 'profile.country_code')
            ->select([
                'companies.id', 'companies.name', 'companies.slug', 'companies.description',
                'companies.website', 'companies.logo', 'companies.verified_at',
                'profile.company_id as directory_profile_id', 'profile.short_description as directory_description',
                'profile.size as directory_size', 'profile.country_code as directory_country_code',
                'profile.industry as directory_industry', 'industry.name as directory_industry_name',
                'industry.labels as directory_industry_labels', 'country.name as directory_country_name',
                'country.labels as directory_country_labels',
            ])
            ->when($filters->id !== null, fn (Builder $query) => $query->whereKey($filters->id))
            ->when($filters->countryCode !== null, fn (Builder $query) => $query->where('profile.country_code', $filters->countryCode))
            ->when($filters->industryId !== null, fn (Builder $query) => $query->where('profile.industry_id', $filters->industryId))
            ->when($filters->size !== null, fn (Builder $query) => $query->whereRaw('LOWER(profile.size) = LOWER(?)', [$filters->size]))
            ->when($filters->verifiedOnly, fn (Builder $query) => $query->whereNotNull('companies.verified_at'))
            ->when($filters->hiringOnly, fn (Builder $query) => $query->whereHas('jobs', fn (Builder $jobs) => $jobs->available()));
        if (filled($filters->search)) {
            BooleanSearch::whereContains($companies, 'companies.name', $filters->search);
        }

        return $this->withAvailableJobCount($companies)->paginate(self::PAGE_SIZE, page: $page);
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
            ->leftJoin('countries as country', 'country.code', '=', 'company_profiles.country_code')
            ->leftJoin('regions as region', fn ($join) => $join
                ->on('region.id', '=', 'company_profiles.region_id')->on('region.country_id', '=', 'country.id'))
            ->leftJoin('cities as city', fn ($join) => $join
                ->on('city.id', '=', 'company_profiles.city_id')->on('city.country_id', '=', 'country.id')
                ->where(fn ($parent) => $parent->whereColumn('city.region_id', 'region.id')
                    ->orWhere(fn ($direct) => $direct->whereNull('city.region_id')->whereNull('company_profiles.region_id'))))
            ->select('company_profiles.*', 'industry.name as industry_name', 'industry.labels as industry_labels',
                'country.name as country_name', 'country.labels as country_labels',
                'region.name as region_name', 'region.labels as region_labels',
                'city.name as city_name', 'city.labels as city_labels')])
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
        return $this->withAvailableJobCount(Company::query());
    }

    private function withAvailableJobCount(Builder $companies): Builder
    {
        return $companies->withCount(['jobs' => fn (Builder $jobs) => $jobs->available()])
            ->orderBy('companies.name')->orderBy('companies.id');
    }

    public function legacyDetails(string $slug): Company
    {
        return Company::with('publicProfile')->where('slug', $slug)
            ->with(['jobs' => fn ($q) => $q->available()->with(['category', 'jobType'])->latest()])
            ->firstOrFail();
    }
}
