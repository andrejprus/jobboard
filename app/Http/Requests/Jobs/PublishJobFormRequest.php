<?php

namespace App\Http\Requests\Jobs;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublishJobFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'intent' => ['sometimes', 'required', Rule::in(['publish', 'save'])],
            'company_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }
}
