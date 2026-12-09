<?php

namespace App\Http\Requests\Employer;

use App\Validation\Recruitment\PeriodFilters;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentInterviewIndexRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'organizer_id' => FluentRule::integer()->nullable()->min(1),
            ...PeriodFilters::rules($this->filled('from')),
        ];
    }
}
