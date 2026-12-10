<?php

namespace App\Http\Requests\Companies;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Models\Companies\CompanyProfile;
use App\Rules\Companies\CompanyFields;
use App\Services\CompanyTeams\CompanyAccess;

final class CompanyProfileRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::COMPANY_MANAGE;

    public function validationData(): array
    {
        return CompanyFields::canonical(parent::validationData());
    }

    public function rules(): array
    {
        $current = CompanyProfile::find($this->scope()->company->id);
        $country = $this->has('country_code') ? $this->input('country_code') : $current?->country_code;

        return CompanyFields::profileRules(false, CompanyFields::country($country), $current);
    }

    public function profileData(): array
    {
        return CompanyFields::documents($this->validated());
    }
}
