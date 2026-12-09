<?php

namespace App\Queries\Applications;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Collection;

final class LegacyApplications
{
    /** @return Collection<int, JobListing> */
    public function employerJobs(User $user, Company $company): Collection
    {
        return $company->jobs()
            ->when(CompanyAccess::isAssignedOnly($user, $company), fn ($q) => $q->whereIn('id', CompanyAccess::assignedJobIds($user, $company)))
            ->with(['applications' => fn ($q) => $q->with('user:id,name')->latest()->orderByDesc('id')])
            ->latest()->orderByDesc('id')->get();
    }

    /** @return Collection<int, Application> */
    public function seekerApplications(User $user): Collection
    {
        return $user->applications()->with('job.company')->latest()->orderByDesc('id')->get();
    }
}
