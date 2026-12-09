<?php

namespace App\Policies;

use App\Models\JobListing;
use App\Models\User;
use App\Support\Companies\CompanyAccess;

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
