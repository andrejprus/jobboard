<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Validation\Recruitment\TaskInput;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateJobRecruitmentRequest extends CompanyRecruitmentRequest
{
    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);
        $this->scope()->jobs(CompanyAccess::JOBS_MANAGE)->findOrFail((int) $this->route('job'), ['id']);

        return true;
    }

    public function rules(): array
    {
        return [
            'assigned_to' => FluentRule::integer()->present()->nullable()->min(1),
            'priority' => FluentRule::field()->required()->in(TaskInput::PRIORITIES),
            'openings' => FluentRule::integer()->required()->between(1, 10000),
        ];
    }
}
