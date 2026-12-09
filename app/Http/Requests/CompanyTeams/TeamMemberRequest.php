<?php

namespace App\Http\Requests\CompanyTeams;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\FieldRule;

abstract class TeamMemberRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TEAM_MANAGE;

    protected function role(): FieldRule
    {
        return FluentRule::field()->required()->in(CompanyAccess::ROLES);
    }

    public function rules(): array
    {
        return [
            'position' => Fields::text(150)->nullable(),
            'permissions' => FluentRule::array()->sometimes()->max(count(CompanyAccess::ABILITIES))
                ->each(FluentRule::string()->distinct()->in(CompanyAccess::ABILITIES)),
            'job_ids' => FluentRule::array()->sometimes()->max(250)->each(Fields::id()->distinct()),
            'active' => FluentRule::boolean()->sometimes(),
        ];
    }
}
