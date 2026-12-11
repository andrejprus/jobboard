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
            'department_id' => Fields::id()->sometimes()->required(),
            'recruiter_id' => Fields::id()->sometimes()->required(),
            'compact_taxonomy' => FluentRule::boolean()->sometimes(),
        ];
    }
}
