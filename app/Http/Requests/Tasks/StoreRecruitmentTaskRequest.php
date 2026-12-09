<?php

namespace App\Http\Requests\Tasks;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;

use App\Services\CompanyTeams\CompanyAccess;
use App\Rules\Tasks\TaskInput;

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
