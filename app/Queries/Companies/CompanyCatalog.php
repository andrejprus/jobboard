<?php

namespace App\Queries\Companies;

use App\Data\Companies\PublicCompanyFilters;
use App\Enums\Companies\CompanySize;
use App\Enums\Jobs\JobWorkMode;
use App\Filters\BooleanSearch;
use App\Filters\JsonFlag;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Companies\CompanyMedia;
use App\Services\CompanyTeams\CompanyAccess;
use App\Support\MinorUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class CompanyCatalog
{
    private const PAGE_SIZE = 15;

    public function paginate(int $page, bool $indexableOnly = false): LengthAwarePaginator
    {
        return $this->visibleCompanies()->with('publicProfile:company_id,privacy,translations')->when($indexableOnly, $this->indexableEmployers(...))
            ->paginate(self::PAGE_SIZE, page: $page);
    }

    public function paginateDirectory(int $page, PublicCompanyFilters $filters, ?User $viewer = null): LengthAwarePaginator
    {
        $criteria = $filters->criteria;
        $companies = $this->publishedCompanies($viewer)->select(['id', 'name', 'slug', 'description', 'website', 'logo', 'verified_at', 'id as directory_company_id'])
            ->with([
                'publicProfile' => fn ($profile) => $profile->select([
                    'company_id', 'short_description', 'tagline', 'industry_id', 'industry', 'country_code', 'region_id', 'city_id',
                    'employee_count', 'size', 'company_type', 'work_modes', 'privacy', 'translations',
                ]),
                ...self::profileGeography(),
                'catalogSelections' => fn ($items) => $items->where('is_public', true)
                    ->whereIn('kind', ['benefits', 'technologies'])
                    ->whereHas('reference', self::enabledReference(...))
                    ->orderBy('reference_id')->limit(6),
                'catalogSelections.reference:id,kind,name,code,labels,icon_code',
                'offices' => fn ($offices) => $offices->where('is_headquarters', true)->where('is_public', true)
                    ->where('is_active', true)->orderBy('id')->limit(1),
                'offices.country:id,code,name,labels', 'offices.city:id,name,labels',
            ])
            ->when($filters->id !== null, fn (Builder $query) => $query->whereKey($filters->id))
            ->when($filters->verifiedOnly, fn (Builder $query) => $query->whereNotNull('verified_at'));
        if (filled($filters->search)) {
            BooleanSearch::apply($companies, $filters->search, function (Builder $query, string $term): void {
                BooleanSearch::whereContainsAny($query, ['name'], [$term]);
                $query->orWhere(fn (Builder $allowed) => $allowed
                    ->whereDoesntHave('publicProfile', fn (Builder $profile) => $profile->where('privacy->business_information', false))
                    ->where(function (Builder $copy) use ($term): void {
                        BooleanSearch::whereContainsAny($copy, ['description'], [$term]);
                        $copy->orWhereHas('publicProfile', function (Builder $profile) use ($term): void {
                            BooleanSearch::whereContainsAny($profile, [
                                'short_name', 'short_description', 'tagline',
                                ...array_map(fn (string $field) => 'translations->'.app()->getLocale().'->'.$field, ['short_description', 'tagline', 'description']),
                            ], [$term]);
                        });
                    }));
            });
        }
        $industryIds = array_values(array_unique(array_filter([$filters->industryId, ...($criteria['industry_ids'] ?? [])])));
        if ($industryIds !== []) {
            $industries = ReferenceEntry::query()->where('kind', 'industries')->where('active', true)->withoutInactiveAncestors()
                ->where(fn (Builder $tree) => $tree->whereKey($industryIds)->orWhereIn('parent_id', $industryIds)
                    ->orWhereHas('parent', fn (Builder $parent) => $parent->whereIn('parent_id', $industryIds))
                    ->orWhereHas('parent.parent', fn (Builder $ancestor) => $ancestor->whereIn('parent_id', $industryIds)))
                ->select('id');
            $companies->where(fn (Builder $query) => $query
                ->whereHas('publicProfile', fn (Builder $profile) => $profile->disclosing('business_information')
                    ->whereIn('industry_id', clone $industries))
                ->orWhere(fn (Builder $other) => $other
                    ->whereDoesntHave('publicProfile', fn (Builder $profile) => $profile->where('privacy->business_information', false))
                    ->whereHas('catalogSelections', fn (Builder $selections) => $selections->where('kind', 'industries')
                        ->where('is_public', true)->whereIn('reference_id', clone $industries))));
        }

        $this->filterProfile($companies, $filters);
        $this->filterGeography($companies, $filters);
        $this->filterReferences($companies, $criteria);
        $this->filterJobs($companies, $filters);

        $companies->withCount(['jobs' => $this->availableJobs(...)]);
        $this->sortDirectory($companies, $filters);

        return $companies->paginate(self::PAGE_SIZE, page: $page);
    }

    /** @param Builder<Company> $companies */
    private function filterProfile(Builder $companies, PublicCompanyFilters $filters): void
    {
        $criteria = $filters->criteria;
        $business = array_intersect_key($criteria, array_flip(['company_type', 'ownership_type_id', 'founded_from', 'founded_to', 'work_mode', 'schedule_type']));
        $career = array_filter(array_intersect_key($criteria, array_flip(PublicCompanyFilters::CAREER_FLAGS)));
        if ($business !== [] || $career !== [] || ! empty($criteria['language_codes'])) {
            $companies->whereHas('publicProfile', function (Builder $profile) use ($business, $career, $criteria): void {
                $profile->disclosing('business_information');
                foreach (['company_type' => 'company_type', 'ownership_type_id' => 'ownership_type_id',
                    'founded_from' => 'founded_year', 'founded_to' => 'founded_year'] as $name => $column) {
                    if (isset($business[$name])) {
                        $profile->where($column, match ($name) {
                            'founded_from' => '>=', 'founded_to' => '<=', default => '='
                        }, $business[$name]);
                    }
                }
                if (isset($business['work_mode'])) {
                    $profile->whereJsonContains('work_modes', $business['work_mode']);
                }
                if (isset($business['schedule_type'])) {
                    $profile->whereJsonContains('workplace->schedule_types', $business['schedule_type']);
                }
                foreach (array_keys($career) as $flag) {
                    $profile->where('career->'.$flag, true);
                }
                foreach ($criteria['language_codes'] ?? [] as $language) {
                    $profile->where(fn (Builder $languages) => $languages->whereJsonContains('company_languages', $language)
                        ->orWhereHas('company.catalogSelections', fn (Builder $row) => $row->where('kind', 'languages')->where('is_public', true)
                            ->whereIn('reference_id', self::enabledReference(ReferenceEntry::query())
                                ->where('kind', 'languages')->where('code', $language)->select('id'))));
                }
            });
        }
        if (isset($criteria['salary_policy'])) {
            $companies->whereHas('publicProfile', fn (Builder $profile) => $profile->disclosing('salary_policy')
                ->where('compensation->salary_transparency_policy', $criteria['salary_policy']));
        }
        $size = $criteria['size_group'] ?? $filters->size;
        if ($size !== null || isset($criteria['employees_min']) || isset($criteria['employees_max'])) {
            $companies->whereHas('publicProfile', function (Builder $profile) use ($size, $criteria): void {
                $profile->disclosing('employees_count');
                if ($size !== null) {
                    $this->filterSize($profile, $size);
                }
                if (isset($criteria['employees_min'])) {
                    $profile->where('employee_count', '>=', $criteria['employees_min']);
                }
                if (isset($criteria['employees_max'])) {
                    $profile->where('employee_count', '<=', $criteria['employees_max']);
                }
            });
        }
    }

    /** @param Builder<CompanyProfile> $profile */
    private function filterSize(Builder $profile, string $size): void
    {
        $range = CompanySize::tryFrom($size)?->employeeRange();
        if ($range === null) {
            BooleanSearch::whereCaseInsensitiveEquals($profile, 'size', $size);

            return;
        }

        $profile->where(fn (Builder $sizeGroup) => $sizeGroup->whereBetween('employee_count', $range)
            ->orWhere(fn (Builder $unknown) => $unknown->whereNull('employee_count')->where('size', $size)));
    }

    /** @param Builder<Company> $companies */
    private function filterGeography(Builder $companies, PublicCompanyFilters $filters): void
    {
        $criteria = $filters->criteria;
        $country = $filters->countryCode;
        $region = $criteria['region_id'] ?? null;
        $cities = $criteria['city_ids'] ?? [];
        $headquarters = (bool) ($criteria['headquarters_only'] ?? false);
        if ($country !== null || $region !== null || $cities !== [] || $headquarters) {
            $companies->where(function (Builder $locations) use ($country, $region, $cities, $headquarters): void {
                $locations->whereHas('publicProfile', fn (Builder $profile) => $profile->disclosing('headquarters_address')
                    ->when($country !== null, fn (Builder $where) => $where->where('country_code', $country))
                    ->when($region !== null, fn (Builder $where) => $where->where('region_id', $region))
                    ->when($cities !== [], fn (Builder $where) => $where->whereIn('city_id', $cities))
                    ->whereNotNull('country_code'))
                    ->orWhere(fn (Builder $visible) => $visible
                        ->whereHas('publicProfile', fn (Builder $profile) => $profile->disclosing('office_addresses')
                            ->when($headquarters, fn (Builder $hq) => $hq->disclosing('headquarters_address')))
                        ->whereHas('offices', fn (Builder $office) => $this->visibleOffice($office)
                            ->when($headquarters, fn (Builder $hq) => $hq->where('is_headquarters', true))
                            ->when($country !== null, fn (Builder $where) => $where->whereRelation('country', 'code', $country))
                            ->when($region !== null, fn (Builder $where) => $where->where('region_id', $region))
                            ->when($cities !== [], fn (Builder $where) => $where->whereIn('city_id', $cities))));
            });
        }
        if (($criteria['has_branches'] ?? false) || ($criteria['international_offices'] ?? false)) {
            $companies->whereHas('publicProfile', fn (Builder $profile) => $profile->disclosing('office_addresses'))
                ->when($criteria['has_branches'] ?? false, fn (Builder $branch) => $branch->whereHas('offices',
                    fn (Builder $office) => $this->visibleOffice($office)->where('is_headquarters', false)))
                ->when($criteria['international_offices'] ?? false, fn (Builder $international) => $international->whereHas('offices',
                    fn (Builder $office) => $this->visibleOffice($office)->whereNotNull('country_id')->whereHas('company.publicProfile.countryReference', fn (Builder $hq) => $hq
                        ->whereColumn($hq->getModel()->getQualifiedKeyName(), '<>', $office->getModel()->qualifyColumn('country_id')))));
        }
    }

    private function visibleOffice(Builder $office): Builder
    {
        return $office->where('is_public', true)->where('is_active', true)
            ->where(fn (Builder $available) => $available->where('is_headquarters', false)
                ->orWhereIn('company_id', CompanyProfile::query()->disclosing('headquarters_address')->select('company_id')));
    }

    /** @param Builder<Company> $companies */
    private function filterReferences(Builder $companies, array $criteria): void
    {
        foreach (PublicCompanyFilters::REFERENCE_LISTS as $field => $kind) {
            $ids = $criteria[$field] ?? [];
            if ($ids === [] || $kind === 'industries') {
                continue;
            }

            if ($kind === 'workplace_facilities') {
                $this->filterFacilities($companies, $ids);

                continue;
            }

            if ($kind === 'company_certification_types') {
                $companies->whereDoesntHave('publicProfile', fn (Builder $profile) => $profile->where('privacy->certifications', false))
                    ->whereHas('certifications', fn (Builder $certificate) => $certificate->where('is_public', true)
                        ->whereIn('certification_type_id', self::enabledReference(ReferenceEntry::query())->whereKey($ids)->select('id')));

                continue;
            }

            $companies->whereDoesntHave('publicProfile', fn (Builder $profile) => $profile->where('privacy->business_information', false));
            $options = fn (Builder $items) => $items->where('kind', $kind)->where('is_public', true)
                ->whereIn('reference_id', self::enabledReference(ReferenceEntry::query())->whereKey($ids)->select('id'));
            if (in_array($kind, ['benefits', 'culture_attributes'], true)) {
                $companies->whereHas('catalogSelections', $options, '=', count($ids));
            } else {
                $companies->whereHas('catalogSelections', $options);
            }
        }
    }

    /** @param Builder<Company> $companies */
    private function filterFacilities(Builder $companies, array $ids): void
    {
        $companies->whereDoesntHave('publicProfile', fn (Builder $profile) => $profile->where('privacy->business_information', false));
        foreach ($ids as $id) {
            $companies->where(fn (Builder $facility) => $facility
                ->whereHas('catalogSelections', fn (Builder $item) => $item->where('kind', 'workplace_facilities')->where('is_public', true)
                    ->where('reference_id', $id)->whereHas('reference', self::enabledReference(...)))
                ->orWhere(fn (Builder $site) => $site->whereHas('publicProfile', fn (Builder $profile) => $profile->disclosing('office_addresses'))
                    ->whereHas('offices', fn (Builder $office) => $this->visibleOffice($office)->whereJsonContains('facility_ids', (int) $id))));
        }
    }

    /** @param Builder<Company> $companies */
    private function filterJobs(Builder $companies, PublicCompanyFilters $filters): void
    {
        $criteria = $filters->criteria;
        $relevant = ['category_id', 'subcategory_id', 'profession_id', 'specialization_id', 'job_type_id', 'job_work_mode',
            'contract_type', 'salary_currency', 'salary_period', 'salary_tax_type', 'salary_min', 'salary_max'];
        if (! $filters->hiringOnly && ! isset($criteria['jobs_min']) && ! ($criteria['public_salary'] ?? false)
            && array_intersect_key($criteria, array_flip($relevant)) === []) {
            return;
        }
        $companies->whereHas('jobs', function (Builder $jobs) use ($criteria): void {
            $jobs->available();
            if (isset($criteria['category_id'])) {
                $jobs->inJobCategory((int) $criteria['category_id']);
            }
            if (isset($criteria['job_type_id'])) {
                $jobs->where('job_type_id', $criteria['job_type_id']);
            }
            $details = array_filter([
                'subcategory_id' => $criteria['subcategory_id'] ?? null,
                'profession_id' => $criteria['profession_id'] ?? null,
                'data->specialization_id' => $criteria['specialization_id'] ?? null,
                'data->conditions->contract_type' => $criteria['contract_type'] ?? null,
                'data->work_format' => JobWorkMode::tryFrom($criteria['job_work_mode'] ?? '')?->referenceCode(),
                'data->salary->currency' => $criteria['salary_currency'] ?? null,
                'data->salary->period' => $criteria['salary_period'] ?? null,
                'data->salary->basis' => $criteria['salary_tax_type'] ?? null,
            ], fn ($value) => $value !== null);
            $requireSalary = ($criteria['public_salary'] ?? false) || isset($criteria['salary_currency']) || isset($criteria['salary_period'])
                || isset($criteria['salary_tax_type']);
            if ($details === [] && ! $requireSalary) {
                return;
            }

            $jobs->whereHas('jobFormDetails', function (Builder $form) use ($details, $requireSalary, $criteria): void {
                foreach ($details as $path => $value) {
                    if ($path === 'data->specialization_id') {
                        $form->whereIn($path, [(int) $value, (string) $value]);
                    } else {
                        $form->where($path, $value);
                    }
                }
                if ($requireSalary) {
                    $this->filterSalary($form, $criteria);
                }
            });
        }, '>=', $criteria['jobs_min'] ?? 1);
    }

    private function filterSalary(Builder $form, array $criteria): void
    {
        JsonFlag::enabled($form, 'data->salary->visible')
            ->where(fn (Builder $available) => $available->whereNotNull('salary_min_minor')->orWhereNotNull('salary_max_minor'));
        $minimum = MinorUnits::of($criteria['salary_min'] ?? null, $criteria['salary_currency'] ?? null);
        $maximum = MinorUnits::of($criteria['salary_max'] ?? null, $criteria['salary_currency'] ?? null);
        if ($minimum !== null) {
            $form->where(fn (Builder $salary) => $salary->where('salary_max_minor', '>=', $minimum)
                ->orWhere(fn (Builder $oneSided) => $oneSided->whereNull('salary_max_minor')->where('salary_min_minor', '>=', $minimum)));
        }
        if ($maximum !== null) {
            $form->where(fn (Builder $salary) => $salary->where('salary_min_minor', '<=', $maximum)
                ->orWhere(fn (Builder $oneSided) => $oneSided->whereNull('salary_min_minor')->where('salary_max_minor', '<=', $maximum)));
        }
    }

    /** @param Builder<Company> $companies */
    private function sortDirectory(Builder $companies, PublicCompanyFilters $filters): void
    {
        $sort = $filters->criteria['sort'] ?? 'relevance';
        if ($sort === 'relevance' && filled($filters->search)) {
            $this->rankNameMatches($companies, $filters->search);
        } elseif ($sort === 'employees_count') {
            $profile = CompanyProfile::query()->whereColumn('company_id', $companies->getModel()->getQualifiedKeyName())
                ->disclosing('employees_count')->select('employee_count');
            $companies->orderByDesc($profile);
        } elseif ($sort === 'active_jobs_count') {
            $companies->orderByDesc('jobs_count');
        } elseif ($sort === 'recently_updated') {
            $companies->orderByDesc('updated_at');
        } elseif (in_array($sort, ['newest_companies', 'oldest_companies'], true)) {
            $companies->orderBy('created_at', $sort === 'newest_companies' ? 'desc' : 'asc');
        }

        $companies->orderBy('name')->orderBy('id');
    }

    /** @param Builder<Company> $companies */
    private function rankNameMatches(Builder $companies, string $search): void
    {
        $variants = BooleanSearch::caseVariants(trim($search, " \"\t\n\r"));
        $companies->withExists([
            'directoryIdentity as directory_exact_name' => fn (Builder $company) => $company->where(function (Builder $names) use ($variants): void {
                foreach ($variants as $variant) {
                    BooleanSearch::whereCaseInsensitiveEquals($names, 'name', $variant, 'or');
                }
            }),
            'directoryIdentity as directory_name_prefix' => fn (Builder $company) => $company->where(function (Builder $names) use ($variants): void {
                foreach ($variants as $variant) {
                    BooleanSearch::whereStartsWith($names, 'name', $variant, 'or');
                }
            }),
            'directoryIdentity as directory_name_match' => fn (Builder $company) => BooleanSearch::apply($company, $search,
                fn (Builder $names, string $term) => BooleanSearch::whereContainsAny($names, ['name'], [$term])),
        ])->orderByDesc('directory_exact_name')->orderByDesc('directory_name_prefix')->orderByDesc('directory_name_match');
    }

    /** @param Builder<ReferenceEntry> $reference
     * @return Builder<ReferenceEntry>
     */
    private static function enabledReference(Builder $reference): Builder
    {
        return $reference->where('active', true)->withoutInactiveAncestors();
    }

    /** @return Builder<Company> */
    public function publishedCompanies(?User $viewer = null): Builder
    {
        return Company::query()->visibleInDirectory($viewer !== null && ! $viewer->isBlocked());
    }

    private static function profileGeography(): array
    {
        return [
            'publicProfile.industryReference:id,kind,name,labels',
            'publicProfile.countryReference:id,code,name,labels',
            'publicProfile.regionReference:id,country_id,name,labels',
            'publicProfile.cityReference:id,country_id,region_id,name,labels',
        ];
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
        return $this->indexableEmployers($this->publishedCompanies())->whereNotNull('slug')
            ->where(fn (Builder $company) => $company
                ->whereHas('jobs', $this->availableJobs(...))
                ->orWhere(fn (Builder $copy) => $copy
                    ->whereDoesntHave('publicProfile', fn (Builder $profile) => $profile->where('privacy->business_information', false))
                    ->where(fn (Builder $visible) => $visible->where('description', '<>', '')
                        ->orWhereHas('publicProfile', fn (Builder $profile) => $profile->where('short_description', '<>', '')
                            ->orWhere('history', '<>', '')))));
    }

    public function details(string $slug, int $page, ?User $viewer = null): array
    {
        $company = $this->publishedCompanies($viewer)->with([
            'user:id,is_demo,blocked_at,account_deleted_at', ...self::profileGeography(),
            'publicProfile.ownershipType:id,kind,name,labels',
            'offices' => fn ($offices) => $offices->where('is_public', true)->where('is_active', true)
                ->orderByDesc('is_headquarters')->orderBy('id')->limit(24),
            'offices.country:id,code,name,labels', 'offices.region:id,name,labels', 'offices.city:id,name,labels',
            'contacts' => fn ($contacts) => $contacts->where('is_public', true)->orderBy('id')->limit(16),
            'socialLinks' => fn ($links) => $links->where('is_public', true)->whereHas('platform', self::enabledReference(...))
                ->orderBy('sort_order')->orderBy('id')->limit(20),
            'socialLinks.platform:id,kind,name,code,labels,icon_code',
            'catalogSelections' => fn ($items) => $items->where('is_public', true)->whereHas('reference', self::enabledReference(...))
                ->orderBy('kind')->orderBy('reference_id')->limit(100),
            'catalogSelections.reference:id,kind,name,code,labels,icon_code',
            'hiringStages' => fn ($stages) => $stages->where('is_public', true)->orderBy('sort_order')->orderBy('id')->limit(24),
            'departments' => fn ($departments) => $departments->where('is_public', true)->where('is_active', true)
                ->orderBy('sort_order')->orderBy('id')->limit(40),
            'certifications' => fn ($credentials) => $credentials->where('is_public', true)->whereHas('type', self::enabledReference(...))
                ->latest('issued_at')->orderByDesc('id')->limit(30),
            'certifications.type:id,kind,name,code,labels,icon_code',
            'documents' => fn ($documents) => $documents->published()->latest()->orderByDesc('id')->limit(24),
        ])->where('slug', $slug)->firstOrFail();
        $profile = $company->publicProfile;
        if ($profile?->discloses('business_information') !== false) {
            $facilities = $company->offices->flatMap(fn ($office): array => $office->facility_ids ?? [])->unique()->all();
            if ($facilities !== []) {
                $items = self::enabledReference(ReferenceEntry::query())->where('kind', 'workplace_facilities')
                    ->whereKey($facilities)->get(['id', 'name', 'code', 'labels', 'icon_code']);
                foreach ($company->offices as $office) {
                    $office->setRelation('publishedFacilities', $items->whereIn('id', $office->facility_ids ?? [])->values());
                }
            }
        }
        if ($profile?->discloses('public_team_members') !== false) {
            $company->load(['members' => fn ($members) => $members->publicContacts()->orderBy('id')->limit(24), 'members.user:id,name']);
        }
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

        $company->setRelation('jobDirections', $jobs->total() ? app(CompanyJobDirections::class)->forCompany($company, app()->getLocale()) : []);

        return [$company, $jobs];
    }

    public function publishedMedia(Company $company, string $file, ?User $viewer = null): string
    {
        $profile = $company->publicProfile()->firstOrFail(['company_id', 'cover_url', 'media', 'media_metadata', 'privacy']);
        $published = $this->publishedCompanies($viewer)->whereKey($company->id)->exists()
            && CompanyMedia::isPublic($profile, $file)
            && ($company->logo === CompanyMedia::url($company->id, $file) || $profile->discloses('media_gallery'));
        $manager = ! $published && $viewer !== null
            && CompanyAccess::permittedCompanyIds($viewer, CompanyAccess::COMPANY_MANAGE)->whereKey($company->id)->exists();
        abort_unless(($published || $manager) && CompanyMedia::isAttached($company, $profile, $file), 404);

        return CompanyMedia::path($company->id, $file);
    }

    public function search(?string $search, array $ids): Collection
    {
        $query = $this->publishedCompanies();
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
        return $this->withAvailableJobCount($this->publishedCompanies());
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
        return $this->publishedCompanies()->with('publicProfile')->where('slug', $slug)
            ->with(['jobs' => fn ($q) => $q->available()->with(['category', 'jobType'])->latest()])
            ->firstOrFail();
    }
}
