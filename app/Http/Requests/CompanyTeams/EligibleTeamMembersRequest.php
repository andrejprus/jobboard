<?php

namespace App\Http\Requests\CompanyTeams;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class EligibleTeamMembersRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::JOBS_VIEW;

    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'page' => Fields::page()->sometimes(),
            'job_id' => FluentRule::integer()->required()->min(1),
            'ability' => FluentRule::field()->nullable()->in([
                CompanyAccess::APPLICATIONS_MANAGE, CompanyAccess::APPLICATIONS_VIEW, CompanyAccess::TASKS_MANAGE,
            ]),
        ];
    }
}
