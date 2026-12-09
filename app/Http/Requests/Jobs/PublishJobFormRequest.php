<?php

namespace App\Http\Requests\Jobs;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\HasFluentRules;

class PublishJobFormRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'revision' => FluentRule::integer()
                ->required()
                ->min(1),
            'intent' => FluentRule::field()
                ->sometimes()
                ->required()
                ->in(['publish', 'save']),
            'company_id' => FluentRule::integer()
                ->sometimes()
                ->required()
                ->min(1),
        ];
    }
}
