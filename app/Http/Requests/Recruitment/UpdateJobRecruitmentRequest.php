<?php

namespace App\Http\Requests\Recruitment;

use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Rules\Tasks\TaskInput;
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
            'assigned_to' => FluentRule::integer()->sometimes()->nullable()->min(1),
            'priority' => FluentRule::field()->sometimes()->required()->in(TaskInput::PRIORITIES),
            'openings' => FluentRule::integer()->sometimes()->required()->between(1, 10000),
        ];
    }
}
