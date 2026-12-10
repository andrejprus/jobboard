<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobStatus;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class JobQuery
{
    public const RELATIONS = ['company', 'category', 'jobType', 'skills'];

    private const SITEMAP_SHARD_SIZE = 1000;

    private const REFERENCE_RELATIONS = ['category:id,name', 'jobType:id,name'];

    private const COMPANY_COLUMNS = ['id', 'name', 'slug', 'logo', 'website', 'description', 'verified_at'];

    private const LIST_COLUMNS = [
        'id', 'company_id', 'category_id', 'job_type_id', 'title', 'slug', 'description',
        'country', 'city', 'currency', 'location', 'salary_range', 'screening_questions', 'status', 'created_at', 'published_at',
    ];

    public function __construct(private readonly JobDiscoveryTaxonomy $taxonomy) {}

    /** @return LengthAwarePaginator<int, JobListing> */
    public function search(array $filters, array $location): LengthAwarePaginator
    {
        $jobs = JobSearchFilters::apply($this->publicList(), $filters, $location);

        return JobSearchFilters::order($jobs, $filters)->paginate(10, page: (int) ($filters['page'] ?? 1));
    }

    /** @return Collection<int, JobListing> */
    public function latestPublic(array $filters = [], array $location = ['country' => null, 'region' => null, 'city' => null]): Collection
    {
        $jobs = JobSearchFilters::apply($this->compactPublicList(), $filters, $location);

        return JobSearchFilters::order($jobs, $filters)->limit(6)->get();
    }

    /** @return Collection<int, JobListing> */
    public function similarTo(string $slug): Collection
    {
        $source = JobListing::query()->publiclyVisible()->where('slug', $slug)
            ->with('skills:id')->firstOrFail(['id', 'category_id']);
        $skillIds = $source->skills->modelKeys();
        if ($source->category_id === null && $skillIds === []) {
            return new Collection;
        }

        $sharedSkills = fn (Builder $skills) => $skills->whereKey($skillIds);

        return $this->compactPublicList()->whereKeyNot($source->id)
            ->where(function (Builder $query) use ($source, $sharedSkills): void {
                $query->whereHas('skills', $sharedSkills);
                if ($source->category_id !== null) {
                    $query->orWhere('category_id', $source->category_id);
                }
            })
            ->withCount(['skills as shared_skills' => $sharedSkills])
            ->orderByDesc('shared_skills')->orderByRaw('COALESCE(published_at, created_at) DESC')->orderByDesc('id')
            ->limit(4)->get();
    }

    /** @return Builder<JobListing> */
    private function compactPublicList(): Builder
    {
        return JobListing::query()->available()
            ->select(['id', 'company_id', 'job_type_id', 'title', 'slug', 'location', 'country', 'city', 'salary_range', 'currency', 'created_at', 'published_at'])
            ->selectRaw('SUBSTR(description, 1, 1000) AS description')
            ->withCardDetails()->with(['company:id,name,logo,verified_at', 'jobType:id,name']);
    }

    /** @return Builder<JobListing> */
    private function publicList(): Builder
    {
        return JobListing::select(self::LIST_COLUMNS)->withCardDetails()->with([
            ...self::REFERENCE_RELATIONS,
            'company' => fn ($company) => $company->select(self::COMPANY_COLUMNS),
        ])->available();
    }

    /** @return LengthAwarePaginator<int, JobListing> */
    public function employerPage(User $user, Company $company, array $params): LengthAwarePaginator
    {
        return $company->jobs()->with(self::RELATIONS)
            ->when(CompanyAccess::hasAbility($user, $company, CompanyAccess::APPLICATIONS_VIEW), fn (Builder $jobs) => $jobs->withCount('applications'))
            ->when(CompanyAccess::isAssignedOnly($user, $company), fn ($q) => $q->whereIn('id', CompanyAccess::assignedJobIds($user, $company)))
            ->when(isset($params['status']), fn ($q) => $q->where('job_listings.status', JobStatus::from($params['status'])))
            ->when(isset($params['lifecycle']), fn ($q) => $q->lifecycle(JobLifecycle::from($params['lifecycle'])))
            ->latest()->orderByDesc('id')->paginate((int) ($params['per_page'] ?? 15), page: (int) ($params['page'] ?? 1));
    }

    public function publiclyVisible(string $slug): JobListing
    {
        return $this->withPublicTaxonomy($this->detailQuery()->publiclyVisible()->where('slug', $slug)->firstOrFail());
    }

    public function visibleTo(string $slug, ?User $viewer): JobListing
    {
        return $this->withPublicTaxonomy($this->detailQuery()->visibleTo($viewer)->where('slug', $slug)->firstOrFail());
    }

    private function withPublicTaxonomy(JobListing $job): JobListing
    {
        $subcategory = $job->jobFormDetails?->data['subcategory_id'] ?? null;
        $job->setRelation('publicTaxonomy', collect($job->category_id === null ? [] : $this->taxonomy->listingHierarchy(
            (int) $job->category_id,
            is_numeric($subcategory) ? (int) $subcategory : null,
        )));

        return $job;
    }

    /** @return Builder<JobListing> */
    private function detailQuery(): Builder
    {
        return JobListing::with([
            ...self::REFERENCE_RELATIONS, 'skills:id,name', 'jobFormDetails',
            'company' => fn ($company) => $company->select(self::COMPANY_COLUMNS)
                ->withAggregate('publicProfile as public_description_document', 'description_document')
                ->withCasts(['public_description_document' => 'array']),
        ]);
    }

    public function employerJob(int $id): JobListing
    {
        return JobListing::with(self::RELATIONS)->findOrFail($id);
    }

    public function forWrite(string|int $id): JobListing
    {
        return JobListing::with('company')->findOrFail($id);
    }

    public function attachHistory(JobListing $job): void
    {
        $job->load('jobFormDetails');
        $job->setRelation('jobHistory', AuditLog::query()
            ->where('subject_type', $job->getMorphClass())->where('subject_id', $job->id)
            ->whereIn('action', ['job.created', 'job.updated', 'job.lifecycle'])
            ->where(fn ($query) => $query->whereNull('meta->sensitive')->orWhere('meta->sensitive', false))
            ->latest()->limit(50)->get(['id', 'actor_id', 'action', 'meta', 'created_at']));
    }

    public function pageMetadata(string $slug): ?JobListing
    {
        $job = JobListing::query()->publiclyVisible()->where('slug', $slug)
            ->first(['id', 'company_id', 'title', 'description', 'slug', 'status', 'country', 'city', 'published_at', 'created_at', 'expires_at']);

        if ($job?->status === JobStatus::Active) {
            $job->load(['company:id,name', 'jobFormDetails:job_id,data']);
        }

        return $job;
    }

    /** @return list<int> */
    public function sitemapShards(): array
    {
        return JobListing::query()->available()->toBase()
            ->selectRaw('id - (id - 1) % ? AS first_id', [self::SITEMAP_SHARD_SIZE])
            ->distinct()->orderBy('first_id')->pluck('first_id')->map(intval(...))->values()->all();
    }

    /** @return list<string> */
    public function sitemapSlugs(int $firstId): array
    {
        if ($firstId < 1 || ($firstId - 1) % self::SITEMAP_SHARD_SIZE !== 0) {
            return [];
        }

        $lastId = $firstId + min(self::SITEMAP_SHARD_SIZE - 1, PHP_INT_MAX - $firstId);

        return JobListing::query()->available()->whereBetween('id', [$firstId, $lastId])
            ->orderBy('id')->pluck('slug')->values()->all();
    }
}
