<?php

namespace App\Http\Requests\AtsPipeline;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentPipelineRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'page' => Fields::page(),
            'job_id' => FluentRule::integer()->nullable()->min(1),
        ];
    }
}
