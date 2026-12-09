<?php

namespace App\Http\Requests\Admin;

use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;

class AdminFilters extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => 'sometimes|nullable|string|max:255',
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:50',
            'sort' => 'sometimes|string|in:id,name,title,email,created_at,status',
            'direction' => 'sometimes|string|in:asc,desc',
            'period' => 'sometimes|string|in:today,week,month,year,all',
            ...LocationFilters::rules(),
            'country' => 'sometimes|nullable|string|max:100',
            'city' => 'sometimes|nullable|string|max:100',
            'locale' => 'sometimes|nullable|string|max:12',
            'category' => 'sometimes|nullable|integer|min:1',
            'company' => 'sometimes|nullable|integer|min:1',
            'status' => 'sometimes|nullable|string|max:32',
            'moderation_status' => 'sometimes|nullable|string|in:approved,hidden,rejected,corrections_requested',
            'role' => 'sometimes|nullable|string|in:candidate,employer,admin',
        ];
    }

    public function pageSize(): int
    {
        return (int) $this->validated('per_page', 20);
    }
}
