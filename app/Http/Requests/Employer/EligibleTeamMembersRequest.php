<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class EligibleTeamMembersRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::JOBS_VIEW;

    public function rules(): array
    {
        return [
            'job_id' => FluentRule::integer()->required()->min(1),
            'ability' => FluentRule::field()->nullable()->in([
                CompanyAccess::APPLICATIONS_MANAGE, CompanyAccess::APPLICATIONS_VIEW, CompanyAccess::TASKS_MANAGE,
            ]),
        ];
    }
}
