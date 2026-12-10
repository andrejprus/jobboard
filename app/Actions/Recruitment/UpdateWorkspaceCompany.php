<?php

namespace App\Actions\Recruitment;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Rules\Companies\CompanyJurisdiction;
use App\Services\Geography\CompanyLocation;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use SanderMuller\FluentValidation\RuleSet;

final class UpdateWorkspaceCompany
{
    public function handle(RecruitmentScope $scope, array $data): Company
    {
        return DB::transaction(function () use ($scope, $data) {
            $company = Company::query()->lockForUpdate()->findOrFail($scope->company->id);
            $company->fill(Arr::only($data, ['name', 'website', 'description', 'logo']))->save();
            $fields = Arr::only($data, [...CompanyProfile::FIELDS, ...CompanyProfile::DOCUMENT_FIELDS]);
            if ($fields !== []) {
                $profile = CompanyProfile::query()->firstOrNew(['company_id' => $company->id]);
                if ($profile->exists || $fields !== ['description_document' => null]) {
                    $updates = CompanyLocation::merge($profile, $fields);
                    $country = $updates['country_code'] ?? null;
                    if (array_key_exists('country_code', $updates) && $country !== $profile->country_code) {
                        $rules = CompanyJurisdiction::rules($country);
                        RuleSet::from($rules)->validate(array_replace($profile->only(array_keys($rules)), Arr::only($updates, array_keys($rules))));
                    }
                    $profile->fill($updates)->save();
                }
            }
            RecruitmentActivity::record($company->id, $scope->actor->id, 'company.updated', 'company', $company->id, ['fields' => array_keys($data)]);

            return $company;
        }, attempts: 3);
    }
}
