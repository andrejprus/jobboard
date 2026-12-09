<?php

namespace App\Http\Requests\Candidate;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreResumeGrantRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('resumes.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'version_id' => FluentRule::integer()->required()->min(1),
            'company_id' => FluentRule::integer()->required()->exists('companies', 'id'),
        ];
    }
}
