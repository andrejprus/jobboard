<?php

namespace App\Http\Requests\AtsPipeline;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;

use SanderMuller\FluentValidation\FluentRule;

final class AssignApplicationRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'assigned_to' => FluentRule::integer()->present()->nullable()->min(1),
        ];
    }
}
