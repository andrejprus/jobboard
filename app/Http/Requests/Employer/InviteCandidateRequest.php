<?php

namespace App\Http\Requests\Employer;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class InviteCandidateRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'company_id' => Fields::id()->sometimes(),
            'job_id' => Fields::id()->required(),
        ];
    }
}
