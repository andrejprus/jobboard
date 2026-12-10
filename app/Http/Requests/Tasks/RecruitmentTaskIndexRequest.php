<?php

namespace App\Http\Requests\Tasks;

use App\Enums\Tasks\TaskStatus;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentTaskIndexRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TASKS_MANAGE;

    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'page' => Fields::page(),
            'status' => FluentRule::enum(TaskStatus::class)->nullable(),
            'assigned_to' => FluentRule::integer()->nullable()->min(1),
        ];
    }
}
