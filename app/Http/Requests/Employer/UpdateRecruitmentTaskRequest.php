<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Validation\Recruitment\TaskInput;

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
