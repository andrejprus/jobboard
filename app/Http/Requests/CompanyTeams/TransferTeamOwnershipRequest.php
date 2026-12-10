<?php

namespace App\Http\Requests\CompanyTeams;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class TransferTeamOwnershipRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TEAM_MANAGE;

    public function rules(): array
    {
        return [
            'member_id' => Fields::id()->required(),
            'confirmed' => FluentRule::field()->required()->rule('accepted'),
        ];
    }
}
