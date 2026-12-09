<?php

namespace App\Http\Requests\Candidate;

use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;

final class CandidateDirectoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...LocationFilters::rules(),
            'search' => 'nullable|string|max:255',
            'profession' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'qualification' => 'nullable|string|max:100',
            'experience' => 'nullable|numeric|min:0|max:100',
            'relocate' => 'nullable|boolean',
            'language' => 'nullable|string|max:100',
            'education' => 'nullable|string|max:150',
            'certificate' => 'nullable|string|max:150',
            'work_format' => 'nullable|string|max:150',
            'available_by' => 'nullable|date_format:Y-m-d',
            'salary_max' => 'nullable|numeric|min:0|max:1000000000',
            'currency' => 'required_with:salary_max|nullable|alpha:ascii|size:3',
        ];
    }
}
