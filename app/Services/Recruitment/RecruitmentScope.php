<?php

namespace App\Services\Recruitment;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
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
        return Application::query()->whereIn('applications.job_id', $this->jobs($ability)->select('id'));
    }

    /** @return Builder<Application> */
    public function applicationsWithCases(string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return $this->applications($ability)
            ->leftJoin('recruitment_cases as cases', function (JoinClause $join) {
                $join->on('cases.application_id', '=', 'applications.id')->where('cases.company_id', $this->company->id);
            })
            ->select([
                'applications.*', 'cases.stage_key', 'cases.public_status', 'cases.stage_changed_at',
                'cases.closing_reason', 'cases.assigned_to',
            ]);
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
