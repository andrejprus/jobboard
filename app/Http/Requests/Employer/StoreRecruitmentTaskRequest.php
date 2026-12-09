<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Validation\Recruitment\TaskInput;

final class StoreRecruitmentTaskRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TASKS_MANAGE;

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['priority' => 'normal', 'status' => 'open']);
    }

    public function rules(): array
    {
        return TaskInput::rules(partial: false);
    }
}
