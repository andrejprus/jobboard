<?php

namespace App\Http\Requests\Companies;

use App\Models\Companies\Company;
use App\Rules\Companies\CompanyFields;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreCompanyRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->isEmployer() === true;
    }

    public function validationData(): array
    {
        return CompanyFields::canonical(parent::validationData());
    }

    public function profileData(): array
    {
        return CompanyFields::documents($this->validated());
    }

    public function rules(): array
    {
        return [
            ...CompanyFields::profileRules(true, CompanyFields::country($this->input('country_code'))),
            'slug' => Fields::text(200)->nullable()->rule('regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D')
                ->rule(Rule::unique(Company::class, 'slug')),
        ];
    }
}
