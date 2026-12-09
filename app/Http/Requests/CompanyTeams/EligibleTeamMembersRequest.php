<?php

namespace App\Http\Requests\CompanyTeams;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class EligibleTeamMembersRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::JOBS_VIEW;

    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'job_id' => FluentRule::integer()->required()->min(1),
            'ability' => FluentRule::field()->nullable()->in([
                CompanyAccess::APPLICATIONS_MANAGE, CompanyAccess::APPLICATIONS_VIEW, CompanyAccess::TASKS_MANAGE,
            ]),
        ];
    }
}
