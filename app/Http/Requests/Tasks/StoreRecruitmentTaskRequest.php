<?php

namespace App\Http\Requests\Tasks;

use App\Enums\Tasks\TaskPriority;
use App\Enums\Tasks\TaskStatus;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Tasks\TaskInput;
use App\Services\CompanyTeams\CompanyAccess;

final class StoreRecruitmentTaskRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TASKS_MANAGE;

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['priority' => TaskPriority::Normal->value, 'status' => TaskStatus::Open->value]);
    }

    public function rules(): array
    {
        return TaskInput::rules(partial: false);
    }
}
