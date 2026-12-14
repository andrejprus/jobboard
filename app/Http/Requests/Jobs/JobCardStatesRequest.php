<?php

namespace App\Http\Requests\Jobs;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class JobCardStatesRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'job_ids' => FluentRule::list()->required()->min(1),
            'job_ids.*' => Fields::id()->required()->distinct(),
        ];
    }
}
