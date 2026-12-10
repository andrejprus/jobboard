<?php

namespace App\Http\Requests\Companies;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\CandidateProfiles\ValidImageFile;
use App\Services\Companies\CompanyMedia;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class CompanyMediaRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::COMPANY_MANAGE;

    public function rules(): array
    {
        if ($this->isMethod('DELETE')) {
            return [];
        }

        return [
            'type' => FluentRule::string()->required()->in(CompanyMedia::TYPES),
            'image' => ValidImageFile::rule($this->input('type') === 'cover' ? 10240 : 5120)->required(),
        ];
    }
}
