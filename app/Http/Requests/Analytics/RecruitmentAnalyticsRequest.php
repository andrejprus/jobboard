<?php

namespace App\Http\Requests\Analytics;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Analytics\PeriodFilters;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

class RecruitmentAnalyticsRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::ANALYTICS_VIEW;

    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'job_id' => FluentRule::integer()->nullable()->min(1),
            ...PeriodFilters::rules($this->filled('from')),
        ];
    }
}
