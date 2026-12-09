<?php

namespace App\Http\Requests\Jobs;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class EmployerJobsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'company_id' => Fields::id()->nullable(),
            'status' => FluentRule::field()->nullable()->in(['active', 'closed']),
            'per_page' => Fields::perPage()->nullable(),
        ];
    }
}
