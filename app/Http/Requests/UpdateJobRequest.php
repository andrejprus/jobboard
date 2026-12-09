<?php

namespace App\Http\Requests;

use App\Support\Cabinets\NativeReferences;
use Illuminate\Foundation\Http\FormRequest;

class UpdateJobRequest extends FormRequest
{
    /**
     * Only employers may edit jobs; ownership of the job is checked by the controller so a
     * missing job is a 404 rather than a 403.
     */
    public function authorize(): bool
    {
        return $this->user()?->isEmployer() ?? false;
    }

    /**
     * Every field is optional; `skills`, when present, replaces the job's skills.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...JobMatchingRules::rules(),
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'currency' => 'nullable|string|size:3',
            'expires_at' => 'nullable|date|after:now',
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'location' => 'sometimes|required|string|max:255',
            'salary_range' => 'sometimes|nullable|string|max:255',
            'category_id' => ['sometimes', 'required', 'integer', NativeReferences::exists('categories', 'categories')],
            'job_type_id' => ['sometimes', 'required', 'integer', NativeReferences::exists('job_types', 'employment_types')],
            'status' => 'sometimes|required|in:active,closed',
            'skills' => 'sometimes|nullable|array',
            'skills.*' => ['integer', 'distinct', NativeReferences::exists('skills', 'skills')],
        ];
    }
}
