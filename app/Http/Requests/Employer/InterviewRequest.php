<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InterviewRequest extends FormRequest
{
    public function authorize(CompanyContext $context): bool
    {
        $context->require(CompanyAccess::INTERVIEWS_MANAGE);

        return true;
    }

    public function rules(): array
    {
        return [
            'application_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer', 'min:1'],
            'starts_at' => ['required_unless:status,cancelled,completed', 'date', 'after:now'],
            'ends_at' => ['required_unless:status,cancelled,completed', 'date', 'after:starts_at'],
            'timezone' => ['required_unless:status,cancelled,completed', 'timezone'],
            'format' => ['required_unless:status,cancelled,completed', Rule::in(['remote', 'onsite', 'phone'])],
            'location' => ['nullable', Rule::when($this->input('format') === 'remote', ['url:https']), 'string', 'max:500'],
            'contact' => ['nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:4000'],
            'organizer_id' => ['nullable', 'integer', 'min:1'],
            'status' => [$this->isMethod('POST') ? 'prohibited' : 'sometimes', Rule::in(['invited', 'cancelled', 'completed'])],
        ];
    }
}
