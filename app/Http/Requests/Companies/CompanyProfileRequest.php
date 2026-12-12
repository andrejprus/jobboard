<?php

namespace App\Http\Requests\Companies;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Models\Companies\CompanyProfile;
use App\Models\Geography\Country;
use App\Rules\Companies\CompanyFields;
use App\Rules\Companies\CompanyManagementRules;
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
        $registrationCountry = $this->input('registration_country_id', $current?->registration_country_id);
        $registrationCode = is_numeric($registrationCountry) ? Country::query()->whereKey((int) $registrationCountry)->value('code') : null;
        $country = $registrationCode ?? ($this->has('country_code') ? $this->input('country_code') : $current?->country_code);

        $departments = (array) $this->input('departments', []);
        $departmentIds = array_filter(array_column(array_slice($departments, 0, 80), 'id'), is_numeric(...));
        $icons = $departmentIds ? $this->scope()->company->departments()
            ->whereKey(array_values($departmentIds))->pluck('icon', 'id')->all() : [];

        return [
            ...CompanyFields::profileRules(false, CompanyFields::country($country), $current),
            ...CompanyManagementRules::profile($this->scope()->company),
            ...CompanyManagementRules::collections($icons, $departments),
        ];
    }

    public function profileData(): array
    {
        return CompanyFields::documents($this->validated());
    }
}
