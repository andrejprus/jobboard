<?php

namespace App\Http\Requests\Tasks;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;

use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Rules\Tasks\TaskInput;

final class UpdateRecruitmentTaskRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TASKS_MANAGE;

    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);
        abort_unless(TaskInput::query($this->scope())->where('id', $this->route('task'))->exists(), 404);

        return true;
    }

    public function rules(): array
    {
        return TaskInput::rules(partial: true);
    }
}
