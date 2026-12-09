<?php

namespace App\Http\Requests\Jobs;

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
            'status' => FluentRule::field()->nullable()->in(['active', 'closed']),
            'per_page' => Fields::perPage()->nullable(),
        ];
    }
}
