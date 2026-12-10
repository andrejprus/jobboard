<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use App\Rules\Jobs\JobFormValidation;
use SanderMuller\FluentValidation\FluentRule;

final class EmployerJobsRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company_id' => Fields::id()->nullable(),
            'status' => FluentRule::field()->nullable()->in(['active', 'closed']),
            'lifecycle' => FluentRule::field()->nullable()->in(['active', 'draft', 'paused', 'closed', 'archived', 'expired']),
            'view' => FluentRule::field()->nullable()->in(['management']),
            'search' => Fields::text(150)->nullable(),
            'priority' => FluentRule::field()->nullable()->in(JobFormValidation::PRIORITIES),
            'department_id' => Fields::id()->nullable(),
            'recruiter_id' => Fields::id()->nullable(),
            'sort' => FluentRule::field()->nullable()->in(['title', 'published_at', 'expires_at', 'views_count', 'applications_count', 'priority']),
            'direction' => FluentRule::field()->nullable()->in(['asc', 'desc']),
            'per_page' => Fields::perPage()->nullable(),
        ];
    }
}
