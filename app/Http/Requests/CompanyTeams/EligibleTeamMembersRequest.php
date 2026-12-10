<?php

namespace App\Http\Requests\CompanyTeams;

use App\Enums\CompanyTeams\CompanyPermission;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Validation\Rules\Enum as EnumRule;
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
            'ability' => FluentRule::field()->nullable()->enum(CompanyPermission::class, fn (EnumRule $rule) => $rule->only([
                CompanyPermission::ApplicationsManage, CompanyPermission::ApplicationsView, CompanyPermission::TasksManage,
            ])),
        ];
    }
}
