<?php

namespace App\Http\Requests\Jobs;

use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobManagementSort;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobStatus;
use App\Enums\System\SortDirection;
use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class EmployerJobsRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company_id' => Fields::id()->nullable(),
            'status' => FluentRule::enum(JobStatus::class)->nullable(),
            'lifecycle' => FluentRule::enum(JobLifecycle::class)->nullable(),
            'view' => FluentRule::field()->nullable()->in(['management']),
            'search' => Fields::text(150)->nullable(),
            'priority' => FluentRule::enum(JobPriority::class)->nullable(),
            'department_id' => Fields::id()->nullable(),
            'recruiter_id' => Fields::id()->nullable(),
            'sort' => FluentRule::enum(JobManagementSort::class)->nullable(),
            'direction' => FluentRule::enum(SortDirection::class)->nullable(),
            'per_page' => Fields::perPage()->nullable(),
        ];
    }
}
