<?php

namespace App\Http\Requests\Candidate;

use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class JobDiscoveryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...LocationFilters::rules(),
            'search' => 'nullable|string|max:255',
            'category_id' => 'nullable|integer|exists:categories,id',
            'type' => 'nullable|integer|exists:job_types,id',
            'location' => 'nullable|string|max:150',
            ...($this->isMethod('POST') ? ['title' => 'required|string|max:100'] : []),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                LocationFilters::resolve($validator->validated());
            }
        }];
    }
}
