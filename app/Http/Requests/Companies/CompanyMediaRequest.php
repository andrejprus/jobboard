<?php

namespace App\Http\Requests\Companies;

use App\Enums\Companies\CompanyMediaType;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\CandidateProfiles\ValidImageFile;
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

        $value = $this->input('type');
        $type = is_string($value) ? CompanyMediaType::tryFrom($value) : null;

        return [
            'type' => FluentRule::string()->required()->enum(CompanyMediaType::class),
            'image' => ValidImageFile::rule(($type ?? CompanyMediaType::Logo)->maximumKibibytes())->required(),
        ];
    }
}
