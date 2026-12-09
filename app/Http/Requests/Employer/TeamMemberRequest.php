<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Validation\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class TeamMemberRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TEAM_MANAGE;

    public function rules(): array
    {
        $creates = $this->isMethod('POST');
        $email = Fields::email();
        $role = FluentRule::field()->required()->in(CompanyAccess::ROLES);

        return [
            'email' => $creates ? $email->required() : $email->prohibited(),
            'role' => $creates ? $role : $role->sometimes(),
            'position' => Fields::text(150)->nullable(),
            'permissions' => FluentRule::array()->sometimes()->max(count(CompanyAccess::ABILITIES))
                ->each(FluentRule::string()->distinct()->in(CompanyAccess::ABILITIES)),
            'job_ids' => FluentRule::array()->sometimes()->max(250)->each(Fields::id()->distinct()),
            'active' => FluentRule::boolean()->sometimes(),
        ];
    }
}
