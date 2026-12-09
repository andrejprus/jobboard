<?php

namespace App\Http\Requests\Employer;

use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentApplicationIndexRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'job_id' => FluentRule::integer()->nullable()->min(1),
            'search' => FluentRule::string()->nullable()->max(150),
            'per_page' => FluentRule::integer()->nullable()->between(1, 50),
        ];
    }
}
