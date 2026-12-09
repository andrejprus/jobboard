<?php

namespace App\Http\Requests\Geography;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class ExportGeographyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['country' => Fields::countryCode()->nullable()];
    }
}
