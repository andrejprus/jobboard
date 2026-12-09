<?php

namespace App\Http\Requests\Employer;

use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentPipelineRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'job_id' => FluentRule::integer()->nullable()->min(1),
        ];
    }
}
