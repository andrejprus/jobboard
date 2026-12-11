<?php

namespace App\Queries\Companies;

use App\Data\Companies\PublicCompanyFilters;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Geography\Country;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Services\Companies\CompanyMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class CompanyCatalog
{
    private const PAGE_SIZE = 15;

    public function paginate(int $page, bool $indexableOnly = false): LengthAwarePaginator
    {
        return $this->visibleCompanies()->when($indexableOnly, $this->indexableEmployers(...))
            ->paginate(self::PAGE_SIZE, page: $page);
    }

    public function paginateDirectory(int $page, PublicCompanyFilters $filters): LengthAwarePaginator
    {
        $companyKey = (new Company)->getQualifiedKeyName();
        $profile = CompanyProfile::query()->whereColumn('company_id', $companyKey);
        $industry = ReferenceEntry::query()->where('kind', 'industries')
            ->where('id', (clone $profile)->select('industry_id'));
        $country = Country::query()->where('code', (clone $profile)->select('country_code'));

        $companies = Company::query()
            ->select(['id', 'name', 'slug', 'description', 'website', 'logo', 'verified_at'])
            ->addSelect([
                'directory_profile_id' => (clone $profile)->select('company_id'),
                'directory_description' => (clone $profile)->select('short_description'),
                'directory_size' => (clone $profile)->select('size'),
                'directory_country_code' => (clone $profile)->select('country_code'),
                'directory_industry' => (clone $profile)->select('industry'),
                'directory_industry_name' => (clone $industry)->select('name'),
                'directory_industry_labels' => $industry->select('labels'),
                'directory_country_name' => (clone $country)->select('name'),
                'directory_country_labels' => $country->select('labels'),
            ])
            ->when($filters->id !== null, fn (Builder $query) => $query->whereKey($filters->id))
            ->when($filters->countryCode !== null, fn (Builder $query) => $query->whereRelation('publicProfile', 'country_code', $filters->countryCode))
            ->when($filters->industryId !== null, fn (Builder $query) => $query->whereRelation('publicProfile', 'industry_id', $filters->industryId))
            ->when($filters->size !== null, fn (Builder $query) => $query
                ->whereHas('publicProfile', fn (Builder $profile) => BooleanSearch::whereCaseInsensitiveEquals($profile, 'size', $filters->size)))
            ->when($filters->verifiedOnly, fn (Builder $query) => $query->whereNotNull('verified_at'))
            ->when($filters->hiringOnly, fn (Builder $query) => $query->whereHas('jobs', $this->availableJobs(...)));
        if (filled($filters->search)) {
            BooleanSearch::whereContains($companies, 'name', $filters->search);
        }

        return $this->withAvailableJobCount($companies)->paginate(self::PAGE_SIZE, page: $page);
    }

    public function hiring(bool $indexableOnly = false): Collection
    {
        return $this->visibleCompanies()->whereHas('jobs', $this->availableJobs(...))
            ->whereHas('user', fn (Builder $owner) => $indexableOnly ? $owner->searchIndexable() : $owner->accountAvailable())
            ->reorder()->orderByDesc('jobs_count')->orderBy('name')->orderBy('id')->limit(4)->get();
    }

    /** @return list<string> */
    public function sitemapSlugs(): array
    {
        return $this->sitemapCompanies()->limit(250)->pluck('slug')->all();
    }

    /** @return Builder<Company> */
    public function sitemapCompanies(): Builder
    {
        return $this->indexableEmployers(Company::query())->whereNotNull('slug')
            ->where(fn (Builder $company) => $company
                ->whereHas('jobs', $this->availableJobs(...))
                ->orWhere('description', '<>', '')
                ->orWhereHas('publicProfile', fn (Builder $profile) => $profile
                    ->where('short_description', '<>', '')->orWhere('history', '<>', '')));
    }

    public function details(string $slug, int $page): array
    {
        $company = Company::query()->with([
            'user:id,is_demo,blocked_at,account_deleted_at', 'publicProfile.industryReference:id,kind,name,labels', 'publicProfile.countryReference:id,code,name,labels',
            'publicProfile.regionReference:id,country_id,name,labels', 'publicProfile.cityReference:id,country_id,region_id,name,labels',
        ])->where('slug', $slug)->firstOrFail();
        $profile = $company->publicProfile;
        if ($profile !== null) {
            $country = $profile->countryReference;
            $region = $profile->regionReference;
            $city = $profile->cityReference;
            if ($country === null || $region?->country_id !== $country->id) {
                $region = null;
                $profile->setRelation('regionReference', null);
            }
            if ($country === null || $city === null || $city->country_id !== $country->id
                || ($profile->region_id === null ? $city->region_id !== null : $region === null || $city->region_id !== $region->id)) {
                $profile->setRelation('cityReference', null);
            }
        }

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
            BooleanSearch::whereContains($query, 'name', $search);
        } else {
            $query->whereKey($ids);
        }

        return $query->orderBy('name')->limit(200)->get(['id', 'name']);
    }

    /** @return Builder<Company> */
    private function visibleCompanies(): Builder
    {
        return $this->withAvailableJobCount(Company::query());
    }

    /**
     * @param  Builder<Company>  $companies
     * @return Builder<Company>
     */
    private function indexableEmployers(Builder $companies): Builder
    {
        return $companies->whereHas('user', static fn (Builder $owner) => $owner->searchIndexable());
    }

    /**
     * @param  Builder<Company>  $companies
     * @return Builder<Company>
     */
    private function withAvailableJobCount(Builder $companies): Builder
    {
        return $companies->withCount(['jobs' => $this->availableJobs(...)])
            ->orderBy('name')->orderBy('id');
    }

    /**
     * @param  Builder<JobListing>  $jobs
     * @return Builder<JobListing>
     */
    private function availableJobs(Builder $jobs): Builder
    {
        return $jobs->available();
    }

    public function legacyDetails(string $slug): Company
    {
        return Company::with('publicProfile')->where('slug', $slug)
            ->with(['jobs' => fn ($q) => $q->available()->with(['category', 'jobType'])->latest()])
            ->firstOrFail();
    }
}
