<?php

namespace App\Http\Requests\Geography;

final class SearchCitiesRequest extends SearchLocationsRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'type' => ['nullable', 'string', 'regex:/^[a-z][a-z_]{0,39}$/']];
    }
}
