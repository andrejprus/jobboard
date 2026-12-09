<?php

namespace App\Actions\Recruitment;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Services\Geography\CompanyLocation;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class UpdateWorkspaceCompany
{
    public function handle(RecruitmentScope $scope, array $data): Company
    {
        $company = $scope->company;
        DB::transaction(function () use ($company, $scope, $data) {
            $company->fill(Arr::only($data, ['name', 'website', 'description', 'logo']))->save();
            $fields = Arr::only($data, [...CompanyProfile::FIELDS, ...CompanyProfile::DOCUMENT_FIELDS]);
            if ($fields !== []) {
                $profile = CompanyProfile::query()->firstOrNew(['company_id' => $company->id]);
                if ($profile->exists || $fields !== ['description_document' => null]) {
                    $profile->fill(CompanyLocation::merge($profile, $fields))->save();
                }
            }
            RecruitmentActivity::record($company->id, $scope->actor->id, 'company.updated', 'company', $company->id, ['fields' => array_keys($data)]);
        });

        return $company;
    }
}
