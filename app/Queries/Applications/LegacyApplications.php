<?php

namespace App\Queries\Applications;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Pagination\Paginator;

final class LegacyApplications
{
    /** @return Paginator<int, JobListing> */
    public function employerJobs(User $user, Company $company, int $page, int $size, ?int $job): Paginator
    {
        return $company->jobs()
            ->when(CompanyAccess::isAssignedOnly($user, $company), fn ($q) => $q->whereIn('id', CompanyAccess::assignedJobIds($user, $company)))
            ->when($job !== null, fn ($query) => $query->whereKey($job))
            ->select(['id', 'title', 'slug', 'status', 'moderation_status', 'company_id', 'created_at'])
            ->withCount('applications')
            ->with(['applications' => fn ($query) => $query->with('user:id,name')->latest()->orderByDesc('id')->limit(50)])
            ->latest()->orderByDesc('id')->simplePaginate($size, page: $page);
    }

    /** @return Paginator<int, Application> */
    public function seekerApplications(User $user, int $page, int $size, ?int $job): Paginator
    {
        return $user->applications()->with(['job:id,title,slug,location,status,company_id', 'job.company:id,name,slug'])
            ->when($job !== null, fn ($query) => $query->where('job_id', $job))
            ->latest()->orderByDesc('id')->simplePaginate($size, page: $page);
    }
}
