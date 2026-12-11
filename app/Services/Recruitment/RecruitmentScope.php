<?php

namespace App\Services\Recruitment;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final readonly class RecruitmentScope
{
    public function __construct(public Company $company, public User $actor) {}

    /** @return Builder<JobListing> */
    public function jobs(string $ability = CompanyAccess::JOBS_VIEW): Builder
    {
        abort_unless(CompanyAccess::hasAbility($this->actor, $this->company, $ability), 403);

        return JobListing::query()->where('company_id', $this->company->id)
            ->when(
                CompanyAccess::isAssignedOnly($this->actor, $this->company),
                fn (Builder $query) => $query->whereIn('id', CompanyAccess::assignedJobIds($this->actor, $this->company)),
            );
    }

    /** @return Builder<Application> */
    public function applications(string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return Application::query()->whereIn((new Application)->qualifyColumn('job_id'), $this->jobs($ability)->select('id'));
    }

    /** @return Builder<Application> */
    public function applicationsWithCases(string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return $this->applications($ability)
            ->withAggregate('recruitmentCase as stage_key', 'stage_key')
            ->withAggregate('recruitmentCase as public_status', 'public_status')
            ->withAggregate('recruitmentCase as stage_changed_at', 'stage_changed_at')
            ->withAggregate('recruitmentCase as closing_reason', 'closing_reason')
            ->withAggregate('recruitmentCase as assigned_to', 'assigned_to');
    }

    public function assertAssignable(?int $userId, int $jobId): void
    {
        if ($userId === null) {
            return;
        }

        $user = User::find($userId);
        if (! $user || ! CompanyAccess::allows($user, $this->company, CompanyAccess::APPLICATIONS_MANAGE, $jobId)) {
            throw ValidationException::withMessages(['assigned_to' => __('recruitment_validation.pipeline.assignee')]);
        }
    }

    public function can(string $ability): bool
    {
        return CompanyAccess::hasAbility($this->actor, $this->company, $ability);
    }
}
