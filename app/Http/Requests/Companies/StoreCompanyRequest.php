<?php

namespace App\Http\Requests\Companies;

use App\Rules\Companies\CompanyFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use SanderMuller\FluentValidation\FluentRule;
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
        return [
            ...CompanyFields::rules(create: true),
            'description_document' => FluentRule::array(['type', 'content'])->nullable(),
        ];
    }
}
