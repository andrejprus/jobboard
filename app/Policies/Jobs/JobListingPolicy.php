<?php

namespace App\Policies\Jobs;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;

class JobListingPolicy
{
    public function view(User $user, JobListing $job): bool
    {
        return CompanyAccess::allows($user, $job->company, CompanyAccess::JOBS_VIEW, $job->id);
    }

    public function update(User $user, JobListing $job): bool
    {
        return CompanyAccess::allows($user, $job->company, CompanyAccess::JOBS_MANAGE, $job->id);
    }
}
