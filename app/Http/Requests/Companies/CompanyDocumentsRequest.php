<?php

namespace App\Http\Requests\Companies;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class CompanyDocumentsRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return ['page' => FluentRule::integer()
            ->sometimes()
            ->min(1)
            ->max(10000)];
    }

    public function canManage(): bool
    {
        $scope = $this->scope();

        return CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::COMPANY_MANAGE);
    }
}
