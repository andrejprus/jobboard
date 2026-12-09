<?php

namespace App\Http\Requests\Geography;

use Illuminate\Foundation\Http\FormRequest;

final class ExportGeographyRequest extends FormRequest
{
    public function rules(): array
    {
        return ['country' => ['nullable', 'string', 'alpha:ascii', 'size:2']];
    }
}
