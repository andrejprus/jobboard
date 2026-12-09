<?php

namespace App\Http\Requests\Candidate;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class CandidateCompanyContextRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'company_id' => FluentRule::integer()->sometimes()->min(1),
        ];
    }
}
