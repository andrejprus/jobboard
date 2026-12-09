<?php

namespace App\Policies\Applications;

use App\Models\Applications\Application;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;

class ApplicationPolicy
{
    public function download(User $user, Application $application): bool
    {
        if ($user->isSeeker()) {
            return (int) $application->user_id === (int) $user->id;
        }

        return $user->isEmployer()
            && $application->withdrawn_at === null
            && CompanyAccess::allows($user, $application->job->company, CompanyAccess::APPLICATIONS_VIEW, $application->job_id);
    }
}
