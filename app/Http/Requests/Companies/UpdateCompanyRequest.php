<?php

namespace App\Http\Requests\Companies;

use App\Models\Company;
use App\Support\Companies\CompanyAccess;
use App\Validation\CompanyFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateCompanyRequest extends FormRequest
{
    use HasFluentRules;

    private ?Company $companyRecord = null;

    public function company(): Company
    {
        return $this->companyRecord ??= Company::query()->findOrFail($this->route('id'));
    }

    public function authorize(): bool
    {
        if (! CompanyAccess::allows($this->user(), $this->company(), CompanyAccess::COMPANY_MANAGE)) {
            throw new HttpResponseException(response()->json(['message' => __('jobboard_validation.company_forbidden')], 403));
        }

        return true;
    }

    public function rules(): array
    {
        return CompanyFields::rules(create: false);
    }
}
