<?php

namespace App\Http\Requests\Geography;

use Illuminate\Foundation\Http\FormRequest;

class SearchLocationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'locale' => ['nullable', 'string', 'regex:/^[a-z]{2,3}(?:-[a-zA-Z]{2,4})?$/'],
            'id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'alpha:ascii', 'size:2'],
            'kind' => ['nullable', 'in:country,region,city'],
            'sort' => ['nullable', 'in:default,name'],
            'page' => ['nullable', 'integer', 'between:1,10000'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ];
    }

    public function locale(): string
    {
        return $this->validated('locale') ?? app()->getLocale();
    }
}
