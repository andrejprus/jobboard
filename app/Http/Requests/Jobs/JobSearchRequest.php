<?php

namespace App\Http\Requests\Jobs;

use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;

final class JobSearchRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...LocationFilters::rules(),
            'search' => 'nullable|string|max:255',
            'category_id' => 'nullable|integer',
            'type' => 'nullable|integer',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'company_id' => 'nullable|integer',
        ];
    }
}
