<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Validation\Recruitment\PeriodFilters;
use SanderMuller\FluentValidation\FluentRule;

class RecruitmentAnalyticsRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::ANALYTICS_VIEW;

    public function rules(): array
    {
        return [
            'job_id' => FluentRule::integer()->nullable()->min(1),
            ...PeriodFilters::rules($this->filled('from')),
        ];
    }
}
