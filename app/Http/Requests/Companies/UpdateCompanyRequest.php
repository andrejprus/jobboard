<?php

namespace App\Http\Requests\Companies;

use App\Http\Resources\Support\MessageResource;
use App\Models\Companies\Company;
use App\Rules\Companies\CompanyFields;
use App\Services\CompanyTeams\CompanyAccess;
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
            throw new HttpResponseException((new MessageResource(__('jobboard_validation.company_forbidden')))
                ->response($this)->setStatusCode(403));
        }

        return true;
    }

    public function rules(): array
    {
        return CompanyFields::rules(create: false);
    }
}
