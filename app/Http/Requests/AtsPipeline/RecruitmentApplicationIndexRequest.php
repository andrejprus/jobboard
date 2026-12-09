<?php

namespace App\Http\Requests\AtsPipeline;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentApplicationIndexRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'page' => Fields::page(),
            'job_id' => FluentRule::integer()->nullable()->min(1),
            'search' => FluentRule::string()->nullable()->max(150),
            'per_page' => FluentRule::integer()->nullable()->between(1, 50),
        ];
    }
}
