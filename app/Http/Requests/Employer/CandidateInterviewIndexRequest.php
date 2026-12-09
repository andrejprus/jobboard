<?php

namespace App\Http\Requests\Employer;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class CandidateInterviewIndexRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'application_id' => FluentRule::integer()->nullable()->min(1),
            'interview_id' => FluentRule::integer()->nullable()->min(1),
        ];
    }
}
