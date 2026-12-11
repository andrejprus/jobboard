<?php

namespace App\Actions\Recruitment;

use App\Actions\Companies\SaveCompanyManagement;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Rules\Companies\CompanyJurisdiction;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Geography\CompanyLocation;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use SanderMuller\FluentValidation\RuleSet;

final class UpdateWorkspaceCompany
{
    public function __construct(private readonly SaveCompanyManagement $management) {}

    public function handle(RecruitmentScope $scope, array $data): Company
    {
        return DB::transaction(function () use ($scope, $data) {
            $company = Company::query()->lockForUpdate()->findOrFail($scope->company->id);
            abort_unless(CompanyAccess::hasAbility($scope->actor, $company, CompanyAccess::COMPANY_MANAGE), 403);
            ApiProblem::when(isset($data['profile_revision']) && (int) $data['profile_revision'] !== $company->profile_revision,
                409, 'company_admin.profile_conflict');

            $company->fill(Arr::only($data, ['name', 'website', 'description', 'logo']))
                ->forceFill(['profile_revision' => $company->profile_revision + 1])->save();
            $fields = Arr::only($data, [...CompanyProfile::FIELDS, ...CompanyProfile::DOCUMENT_FIELDS]);
            if ($fields !== []) {
                $profile = CompanyProfile::query()->firstOrNew(['company_id' => $company->id]);
                if ($profile->exists || $fields !== ['description_document' => null]) {
                    $updates = CompanyLocation::merge($profile, $fields);
                    $country = $updates['country_code'] ?? null;
                    if (array_key_exists('country_code', $updates) && $country !== $profile->country_code
                        && ! isset($updates['registration_country_id']) && $profile->registration_country_id === null) {
                        $rules = CompanyJurisdiction::rules($country);
                        RuleSet::from($rules)->validate(array_replace($profile->only(array_keys($rules)), Arr::only($updates, array_keys($rules))));
                    }
                    $profile->fill($this->management->normalize($company, $profile, $scope->actor, $updates))->save();
                }
            }
            $this->management->saveCollections($company, $data);
            RecruitmentActivity::record($company->id, $scope->actor->id, 'company.updated', 'company', $company->id, ['fields' => array_keys($data)]);

            return $company;
        }, attempts: 3);
    }
}
