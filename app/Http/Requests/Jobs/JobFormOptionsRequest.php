<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Companies\CompanyPageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class JobFormOptionsRequest extends CompanyPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...($this->routeIs('audience.admin.jobs.form-options') ? [
                'company_id' => Fields::id()->required(),
                'company_office_id' => Fields::id()->sometimes()->required(),
            ] : []),
            'department_id' => Fields::id()->sometimes()->required(),
            'recruiter_id' => Fields::id()->sometimes()->required(),
            'compact_taxonomy' => FluentRule::boolean()->sometimes(),
        ];
    }
}
