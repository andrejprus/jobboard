<?php

namespace App\Http\Requests\Companies;

use App\Models\Companies\Company;
use App\Models\Geography\Country;
use App\Models\Users\User;
use App\Rules\Companies\CompanyFields;
use App\Rules\Companies\CompanyManagementRules;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveAdminCompanyRequest extends FormRequest
{
    use HasFluentRules;

    protected function prepareForValidation(): void
    {
        $keys = $this->isMethod('post') ? $this->headers->all('Idempotency-Key') : [];
        $this->merge(['request_uuid' => count($keys) > 1 ? $keys : ($keys[0] ?? null)]);
    }

    public function rules(): array
    {
        $company = $this->route('company');
        $company = $company instanceof Company ? $company : null;
        $current = $company?->publicProfile;
        $registrationCountry = $this->input('registration_country_id', $current?->registration_country_id);
        $registrationCode = is_numeric($registrationCountry) ? Country::query()->whereKey((int) $registrationCountry)->value('code') : null;
        $country = $registrationCode ?? $this->input('country_code', $current?->country_code);
        $departments = (array) $this->input('departments', []);
        $departmentIds = array_filter(array_column($departments, 'id'), is_numeric(...));
        $icons = $company && $departmentIds
            ? $company->departments()->whereKey(array_values($departmentIds))->pluck('icon', 'id')->all() : [];

        return [
            ...CompanyFields::profileRules(true, CompanyFields::country($country), $current),
            ...CompanyManagementRules::profile($company),
            ...CompanyManagementRules::collections($icons, $departments),
            'owner_id' => $this->isMethod('post')
                ? Fields::id()->required()->rule(Rule::exists(User::class, 'id'))
                : FluentRule::field()->rule('missing'),
            'user_id' => FluentRule::field()->rule('missing'),
            'company_status' => FluentRule::field()->rule('missing'),
            'verified_at' => FluentRule::field()->rule('missing'),
            'verified_by' => FluentRule::field()->rule('missing'),
            'verification_status' => FluentRule::field()->rule('missing'),
            'publishing_restricted' => FluentRule::field()->rule('missing'),
            'request_uuid' => FluentRule::uuid()->nullable(),
        ];
    }

    public function profileData(): array
    {
        return CompanyFields::documents($this->validated());
    }
}
