<?php

namespace App\Http\Requests\CompanyTeams;

use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Validation\Rules\Enum as EnumRule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\FieldRule;

abstract class TeamMemberRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TEAM_MANAGE;

    public function validationData(): array
    {
        $data = parent::validationData();
        foreach (['job_title' => 'position', 'is_active' => 'active', 'assigned_jobs' => 'job_ids'] as $alias => $field) {
            if (array_key_exists($alias, $data)) {
                $data[$field] = $data[$alias];
            }
        }

        return $data;
    }

    protected function role(): FieldRule
    {
        return FluentRule::field()->required()->enum(TeamMemberRole::class, fn (EnumRule $rule) => $rule->only(TeamMemberRole::delegable()));
    }

    public function rules(): array
    {
        return [
            'department_id' => Fields::id()->nullable(),
            'position' => Fields::text(150)->nullable(),
            'permissions' => FluentRule::array()->sometimes()->max(count(CompanyPermission::cases()))
                ->each(FluentRule::string()->distinct()->enum(CompanyPermission::class)),
            'job_ids' => FluentRule::array()->sometimes()->max(250)->each(Fields::id()->distinct()),
            'active' => FluentRule::boolean()->sometimes(),
        ];
    }
}
