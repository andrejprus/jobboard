<?php

namespace App\Http\Requests\Interviews;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Analytics\PeriodFilters;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentInterviewIndexRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'page' => Fields::page(),
            'organizer_id' => FluentRule::integer()->nullable()->min(1),
            ...PeriodFilters::rules($this->filled('from')),
        ];
    }
}
