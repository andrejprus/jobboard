<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TeamMemberRequest extends FormRequest
{
    public function authorize(CompanyContext $context): bool
    {
        $context->require(CompanyAccess::TEAM_MANAGE);

        return true;
    }

    public function rules(): array
    {
        return [
            'email' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'email', 'max:255'],
            'role' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'required', Rule::in(CompanyAccess::ROLES)],
            'position' => ['nullable', 'string', 'max:150'],
            'permissions' => ['sometimes', 'array', 'max:'.count(CompanyAccess::ABILITIES)],
            'permissions.*' => ['string', 'distinct', Rule::in(CompanyAccess::ABILITIES)],
            'job_ids' => ['sometimes', 'array', 'max:250'],
            'job_ids.*' => ['integer', 'distinct', 'min:1'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
