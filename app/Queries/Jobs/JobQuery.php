<?php

namespace App\Queries\Jobs;

use App\Filters\Geography\LocationFilters;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Pagination\LengthAwarePaginator;

final class JobQuery
{
    public const RELATIONS = ['company', 'category', 'jobType', 'skills'];

    /** @return LengthAwarePaginator<int, JobListing> */
    public function search(array $filters, array $location): LengthAwarePaginator
    {
        return LocationFilters::jobsAt(JobListing::with(self::RELATIONS)->available()->filter($filters), $location)
            ->when(isset($filters['country']), fn ($q) => $q->where('country', $filters['country']))
            ->when(isset($filters['city']), fn ($q) => $q->where('city', $filters['city']))
            ->when(isset($filters['company_id']), fn ($q) => $q->where('company_id', $filters['company_id']))
            ->latest()->orderByDesc('id')->paginate(10, page: (int) ($filters['page'] ?? 1));
    }

    /** @return LengthAwarePaginator<int, JobListing> */
    public function employerPage(User $user, Company $company, array $params): LengthAwarePaginator
    {
        return $company->jobs()->with(self::RELATIONS)->withCount('applications')
            ->when(CompanyAccess::isAssignedOnly($user, $company), fn ($q) => $q->whereIn('id', CompanyAccess::assignedJobIds($user, $company)))
            ->when(isset($params['status']), fn ($q) => $q->where('status', $params['status']))
            ->latest()->orderByDesc('id')->paginate((int) ($params['per_page'] ?? 15), page: (int) ($params['page'] ?? 1));
    }

    public function publiclyVisible(string $slug): JobListing
    {
        return JobListing::with([...self::RELATIONS, 'jobFormDetails'])->publiclyVisible()->where('slug', $slug)->firstOrFail();
    }

    public function visibleTo(string $slug, ?User $viewer): JobListing
    {
        return JobListing::with([...self::RELATIONS, 'jobFormDetails'])->visibleTo($viewer)->where('slug', $slug)->firstOrFail();
    }

    public function employerJob(int $id): JobListing
    {
        return JobListing::with(self::RELATIONS)->withCount('applications')->findOrFail($id);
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
            ->latest()->limit(50)->get(['id', 'actor_id', 'action', 'meta', 'created_at']));
    }

    public function pageMetadata(string $slug): ?JobListing
    {
        return JobListing::query()->available()->where('slug', $slug)->first(['title', 'description', 'slug']);
    }
}
