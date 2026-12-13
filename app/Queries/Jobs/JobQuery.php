<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobStatus;
use App\Filters\Geography\LocationFilters;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Jobs\Seo\JobSeoEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Pagination\LengthAwarePaginator;

final class JobQuery
{
    /** @return array<int|string, string|\Closure> */
    public static function employerRelations(): array
    {
        return ['company', 'category.referenceEntry:id,kind,native_id,labels,active', 'jobType', 'skills',
            'jobFormDetails' => self::occupationDetails(...)];
    }

    /** @param HasOne<JobFormDetails, JobListing> $details */
    private static function occupationDetails(HasOne $details): void
    {
        $details->withOccupation()->with([
            'visibleCertifications:id,name,labels',
            'additionalCategories' => static fn ($categories) => $categories->visibleForDiscovery(),
        ]);
    }

    private const SITEMAP_SHARD_SIZE = 1000;

    private const SEO_COLUMNS = [
        'id', 'company_id', 'title', 'slug', 'status', 'moderation_status', 'is_draft', 'archived_at',
        'paused_at', 'published_at', 'expires_at', 'updated_at',
    ];

    private const SEO_RELATIONS = ['company:id,user_id,name,slug', 'company.user:id,is_demo,blocked_at,account_deleted_at', 'jobFormDetails:job_id,data,updated_at'];

    private const REFERENCE_RELATIONS = ['category:id,name', 'category.referenceEntry:id,kind,native_id,labels,active', 'jobType:id,name'];

    private const COMPANY_COLUMNS = ['id', 'name', 'slug', 'logo', 'website', 'description', 'verified_at'];

    private const LIST_COLUMNS = [
        'id', 'company_id', 'category_id', 'job_type_id', 'title', 'slug', 'description',
        'country', 'city', 'currency', 'location', 'salary_range', 'screening_questions', 'status', 'created_at', 'published_at',
    ];

    public function __construct(private readonly JobDiscoveryTaxonomy $taxonomy, private readonly JobSeoEligibility $seo) {}

    /** @return LengthAwarePaginator<int, JobListing> */
    public function search(array $filters, array $location): LengthAwarePaginator
    {
        $jobs = JobSearchFilters::apply($this->publicList(), $filters, $location);

        return JobSearchFilters::order($jobs, $filters)->paginate(10, page: (int) ($filters['page'] ?? 1));
    }

    /** @return Collection<int, JobListing> */
    public function latestPublic(array $filters = [], array $location = ['country' => null, 'region' => null, 'city' => null], bool $indexableOnly = false, ?array $professions = null): Collection
    {
        $jobs = JobSearchFilters::apply($this->compactPublicList($indexableOnly), $filters, $location, $professions);

        return JobSearchFilters::order($jobs, $filters)->limit(6)->get();
    }

    /** @return Collection<int, JobListing> */
    public function offlineSnapshot(): Collection
    {
        return JobSearchFilters::order($this->publicSummaries(), [])->limit(6)->get();
    }

    public function publicSummaryPage(int $page, array $filters = [], ?array $location = null): LengthAwarePaginator
    {
        $jobs = $this->publicSummaries(indexableOnly: true);
        if ($location !== null) {
            JobSearchFilters::apply($jobs, $filters, $location);
        }

        return JobSearchFilters::order($jobs, $filters)->paginate(10, page: $page);
    }

    /** @return Builder<JobListing> */
    private function publicSummaries(bool $indexableOnly = false): Builder
    {
        return JobListing::query()->availableForDiscovery($indexableOnly)
            ->select(['id', 'company_id', 'title', 'slug', 'country', 'city'])
            ->with('company:id,name');
    }

    /** @return Collection<int, JobListing> */
    public function similarTo(string $slug): Collection
    {
        $source = JobListing::query()->publiclyVisible()->where('slug', $slug)
            ->with(['skills:id', 'jobFormDetails' => static fn ($form) => $form->withOccupation()])->firstOrFail(['id', 'category_id']);
        $profession = $source->jobFormDetails?->profession?->id;
        $branch = $source->jobFormDetails?->subcategory?->id;
        $skillIds = $source->skills->modelKeys();

        $sharedSkills = fn (Builder $skills) => $skills->whereKey($skillIds);

        return $this->compactPublicList()->whereKeyNot($source->id)
            ->where(function (Builder $query) use ($source, $sharedSkills): void {
                $query->whereHas('skills', $sharedSkills);
                $query->orWhere('category_id', $source->category_id);
            })
            ->when($profession, static fn (Builder $jobs) => $jobs->withExists([
                'jobFormDetails as same_profession' => static fn (Builder $form) => $form->where('profession_id', $profession),
            ])->orderByDesc('same_profession'))
            ->when($branch, static fn (Builder $jobs) => $jobs->withExists([
                'jobFormDetails as same_branch' => static fn (Builder $form) => $form->where('subcategory_id', $branch),
            ])->orderByDesc('same_branch'))
            ->withCount(['skills as shared_skills' => $sharedSkills])
            ->orderByDesc('shared_skills')->orderByPublication()->orderByDesc('id')
            ->limit(4)->get();
    }

    /** @return Builder<JobListing> */
    private function compactPublicList(bool $indexableOnly = false): Builder
    {
        return JobListing::query()->availableForDiscovery($indexableOnly)
            ->select(['id', 'company_id', 'category_id', 'job_type_id', 'title', 'slug', 'description', 'location', 'country', 'city', 'salary_range', 'currency', 'created_at', 'published_at'])
            ->withCardDetails()->with(['company:id,name,logo,verified_at', 'jobType:id,name']);
    }

    /** @return Builder<JobListing> */
    private function publicList(): Builder
    {
        return JobListing::select(self::LIST_COLUMNS)->withCardDetails()->with([
            ...self::REFERENCE_RELATIONS,
            'company' => fn ($company) => $company->select(self::COMPANY_COLUMNS),
        ])->availableForDiscovery();
    }

    /** @return LengthAwarePaginator<int, JobListing> */
    public function employerPage(User $user, Company $company, array $params): LengthAwarePaginator
    {
        return $company->jobs()->with(self::employerRelations())
            ->when(CompanyAccess::hasAbility($user, $company, CompanyAccess::APPLICATIONS_VIEW), fn (Builder $jobs) => $jobs->withCount('applications'))
            ->when(CompanyAccess::isAssignedOnly($user, $company), fn ($q) => $q->whereIn('id', CompanyAccess::assignedJobIds($user, $company)))
            ->when(isset($params['status']), fn ($q) => $q->where($q->getModel()->qualifyColumn('status'), JobStatus::from($params['status'])))
            ->when(isset($params['lifecycle']), fn ($q) => $q->lifecycle(JobLifecycle::from($params['lifecycle'])))
            ->latest()->orderByDesc('id')->paginate((int) ($params['per_page'] ?? 15), page: (int) ($params['page'] ?? 1));
    }

    public function publiclyVisible(string $slug): JobListing
    {
        return $this->withPublicTaxonomy($this->detailQuery()->publiclyVisible()->withDiscoverableEmployer()->where('slug', $slug)->firstOrFail());
    }

    public function visibleTo(string $slug, ?User $viewer): JobListing
    {
        return $this->withPublicTaxonomy($this->detailQuery()->visibleTo($viewer)->where('slug', $slug)->firstOrFail());
    }

    private function withPublicTaxonomy(JobListing $job): JobListing
    {
        $subcategory = $job->jobFormDetails->data['subcategory_id'] ?? null;
        $job->setRelation('publicTaxonomy', collect($this->taxonomy->listingHierarchy(
            (int) $job->category_id,
            is_numeric($subcategory) ? (int) $subcategory : null,
        )));

        return $job;
    }

    /** @return Builder<JobListing> */
    private function detailQuery(): Builder
    {
        return JobListing::with([
            ...self::REFERENCE_RELATIONS, 'skills' => static fn ($skills) => $skills->visibleForDiscovery()->select($skills->getRelated()->qualifyColumns(['id', 'name'])),
            'jobFormDetails' => self::occupationDetails(...),
            'coverImage.asset',
            'company' => fn ($company) => $company->select(self::COMPANY_COLUMNS)
                ->withAggregate('publicProfile as public_description_document', 'description_document')
                ->withCasts(['public_description_document' => 'array']),
        ]);
    }

    public function employerJob(int $id): JobListing
    {
        return JobListing::with(self::employerRelations())->findOrFail($id);
    }

    public function forWrite(string|int $id): JobListing
    {
        return JobListing::with('company')->findOrFail($id);
    }

    public function attachHistory(JobListing $job): void
    {
        $job->load(['jobFormDetails' => static fn ($form) => $form->withOccupation()]);
        $job->setRelation('jobHistory', AuditLog::query()
            ->where('subject_type', $job->getMorphClass())->where('subject_id', $job->id)
            ->whereIn('action', ['job.created', 'job.updated', 'job.lifecycle'])
            ->where(fn ($query) => $query->whereNull('meta->sensitive')->orWhere('meta->sensitive', false))
            ->latest()->limit(50)->get(['id', 'actor_id', 'action', 'meta', 'created_at']));
    }

    public function pageMetadata(string $slug): ?JobListing
    {
        $job = JobListing::query()->publiclyVisible()->where('slug', $slug)
            ->with([...self::SEO_RELATIONS, 'jobType:id,name,slug', 'skills:id,name'])
            ->first([...self::SEO_COLUMNS, 'category_id', 'job_type_id', 'description', 'country', 'city', 'location', 'salary_range']);

        if ($job === null) {
            return null;
        }

        $form = $job->jobFormDetails->data ?? [];
        $wanted = [
            'employment_types' => [$job->jobType?->slug],
            'work_formats' => [$form['work_format'] ?? null],
            'education_levels' => [$form['education_level'] ?? null],
            'contract_types' => [$form['conditions']['contract_type'] ?? null],
            'benefits' => (array) ($form['benefit_codes'] ?? []),
        ];
        $codes = array_values(array_unique(array_filter(array_merge(...array_values($wanted)), is_string(...))));
        $labels = ReferenceEntry::query()->whereIn('kind', array_keys($wanted))->whereIn('code', $codes)
            ->get(['kind', 'code', 'name', 'labels'])
            ->mapWithKeys(fn (ReferenceEntry $entry): array => [
                $entry->kind.':'.$entry->code => ReferenceCatalog::label($entry, app()->getLocale()),
            ])->all();
        $job->setRelation('seoReferenceLabels', $labels);

        return $job;
    }

    /** @return list<array{title: string, url: string, company: ?string}> */
    public function relatedSeoJobs(JobListing $job): array
    {
        $skillIds = $job->skills->modelKeys();
        $sharedSkills = static fn (Builder $skills) => $skills->whereKey($skillIds);

        return $this->sitemapJobs()->whereKeyNot($job->id)
            ->where(function (Builder $related) use ($job, $sharedSkills): void {
                $related->whereHas('skills', $sharedSkills);
                $related->orWhere('category_id', $job->category_id);
            })->withCount(['skills as shared_skills' => $sharedSkills])
            ->orderByDesc('shared_skills')->latest('published_at')->orderByDesc('id')
            ->lazy(32)->filter($this->seo->indexable(...))->take(4)
            ->map(static fn (JobListing $related): array => [
                'title' => $related->title, 'url' => route('web.jobs.show', ['slug' => $related->slug], absolute: false), 'company' => $related->company?->name,
            ])->values()->all();
    }

    /** @return list<array{title: string, path: string}> */
    public function taxonomyLinks(JobListing $job, string $locale): array
    {
        if (! $this->seo->indexable($job)) {
            return [];
        }

        $form = $job->jobFormDetails->data ?? [];
        $subcategory = $form['subcategory_id'] ?? null;
        $taxonomy = $this->taxonomy->listingHierarchy(
            (int) $job->category_id,
            is_numeric($subcategory) ? (int) $subcategory : null,
        );

        return array_map(static function (array $node) use ($locale): array {
            $entry = $node['entry'];
            $label = $entry instanceof Category && $entry->referenceEntry !== null ? $entry->referenceEntry : $entry;

            return [
                'title' => ReferenceCatalog::label($label, $locale, fallbackName: $entry->name),
                'path' => route('web.discovery.taxonomy', ['kind' => $node['kind']->value, 'entry' => $entry->id], absolute: false),
            ];
        }, $taxonomy);
    }

    /** @return list<array{title:string, path:string}> */
    public function locationLinks(JobListing $job, string $locale): array
    {
        if (! $this->seo->indexable($job)) {
            return [];
        }

        $links = [];
        $form = $job->jobFormDetails->data ?? [];
        $coordinates = [
            'country_code' => $form['location']['country'] ?? $job->country,
            'region_id' => $form['location']['region_id'] ?? null,
            'city_id' => $form['location']['city_id'] ?? null,
        ];
        $place = LocationFilters::resolve(array_filter($coordinates, static fn (mixed $value): bool => is_int($value) || is_string($value)), fail: false);
        if ($place['errors'] !== []) {
            return $links;
        }
        foreach (['countries' => 'country', 'regions' => 'region', 'cities' => 'city'] as $kind => $level) {
            $entry = $place[$level];
            if ($entry !== null) {
                $links[] = [
                    'title' => ReferenceCatalog::label($entry, $locale, fallbackName: $entry->name),
                    'path' => route('web.discovery.geography', ['kind' => $kind, 'entry' => $entry->id], absolute: false),
                ];
            }
        }

        return $links;
    }

    /** @return list<int> */
    public function sitemapShards(): array
    {
        $shards = [];
        foreach ($this->sitemapJobs()->lazyById(256) as $job) {
            $firstId = intdiv($job->id - 1, self::SITEMAP_SHARD_SIZE) * self::SITEMAP_SHARD_SIZE + 1;
            if (! isset($shards[$firstId]) && $this->seo->indexable($job)) {
                $shards[$firstId] = $firstId;
            }
        }

        return array_values($shards);
    }

    /** @return list<string> */
    public function sitemapSlugs(int $firstId): array
    {
        return array_column($this->sitemapEntries($firstId), 'slug');
    }

    /** @return list<array{slug: string, lastmod: ?string}> */
    public function sitemapEntries(int $firstId): array
    {
        if ($firstId < 1 || ($firstId - 1) % self::SITEMAP_SHARD_SIZE !== 0) {
            return [];
        }

        $lastId = $firstId + min(self::SITEMAP_SHARD_SIZE - 1, PHP_INT_MAX - $firstId);

        return $this->sitemapJobs()->whereBetween('id', [$firstId, $lastId])
            ->lazyById(256)->filter($this->seo->indexable(...))
            ->map(static function (JobListing $job): array {
                $updated = $job->updated_at;
                $formUpdated = $job->jobFormDetails?->updated_at;
                if ($formUpdated !== null && ($updated === null || $formUpdated->greaterThan($updated))) {
                    $updated = $formUpdated;
                }

                return ['slug' => $job->slug, 'lastmod' => $updated?->toAtomString()];
            })->values()->all();
    }

    /** @return Builder<JobListing> */
    private function sitemapJobs(): Builder
    {
        return JobListing::query()->available()->select(self::SEO_COLUMNS)->with(self::SEO_RELATIONS)
            ->where(fn (Builder $publication) => $publication->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->withIndexableEmployer();
    }
}
