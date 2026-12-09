<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;
use App\Support\Companies\CompanyAccess;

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
