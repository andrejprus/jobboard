<?php

namespace App\Http\Requests;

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
            'title' => 'required|string|max:255',
            'company_name' => 'required|string|max:255',
            'description' => 'required|string',
            'location' => 'required|string|max:255',
            'salary_range' => 'nullable|string|max:255',
            'category_id' => 'required|integer|exists:categories,id',
            'job_type_id' => 'required|integer|exists:job_types,id',
            'skills' => 'nullable|array',
            'skills.*' => 'integer|distinct|exists:skills,id',
        ];
    }
}
