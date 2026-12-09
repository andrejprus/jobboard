<?php

namespace App\Http\Requests;

use App\Support\Cabinets\NativeReferences;
use Illuminate\Foundation\Http\FormRequest;

class StoreJobRequest extends FormRequest
{
    /**
     * Only employers may post jobs (also enforced by the `role:employer` route middleware).
     */
    public function authorize(): bool
    {
        return $this->user()?->isEmployer() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * `company_name` renames (or creates) the employer's company and `skills` is synced to the
     * pivot table; neither is a job_listings column.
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
            'title' => 'required|string|max:255',
            'company_id' => 'sometimes|integer|min:1',
            'company_name' => 'required|string|max:255',
            'description' => 'required|string',
            'location' => 'required|string|max:255',
            'salary_range' => 'nullable|string|max:255',
            'category_id' => ['required', 'integer', NativeReferences::exists('categories', 'categories')],
            'job_type_id' => ['required', 'integer', NativeReferences::exists('job_types', 'employment_types')],
            'skills' => 'nullable|array',
            'skills.*' => ['integer', 'distinct', NativeReferences::exists('skills', 'skills')],
        ];
    }
}
