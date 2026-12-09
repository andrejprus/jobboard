<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Validation\Recruitment\TaskInput;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentTaskIndexRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TASKS_MANAGE;

    public function rules(): array
    {
        return [
            'status' => FluentRule::field()->nullable()->in(TaskInput::STATUSES),
            'assigned_to' => FluentRule::integer()->nullable()->min(1),
        ];
    }
}
