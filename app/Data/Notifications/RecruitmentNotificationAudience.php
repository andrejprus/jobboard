<?php

namespace App\Data\Notifications;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;

final readonly class RecruitmentNotificationAudience
{
    /**
     * @param  Builder<Application>|null  $visibleApplications
     * @param  Builder<Application>|null  $applicationsWithVisibleOffers
     * @param  Builder<JobListing>|null  $assignedTaskJobs
     */
    public function __construct(
        public User $actor,
        public Company $company,
        public bool $canManageTeam,
        public ?Builder $visibleApplications,
        public ?Builder $applicationsWithVisibleOffers,
        public bool $canManageTasks,
        public ?Builder $assignedTaskJobs,
    ) {}
}
