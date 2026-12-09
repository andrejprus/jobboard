<?php

namespace App\Http\Requests\Companies;

use App\Validation\CompanyFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreCompanyRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        if ($this->user()->company) {
            throw new HttpResponseException(response()->json(['message' => __('jobboard_validation.company_exists')], 409));
        }

        return true;
    }

    public function rules(): array
    {
        return CompanyFields::rules(create: true);
    }
}
