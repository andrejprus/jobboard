<?php

namespace App\Http\Requests\Jobs;

use App\Models\Company;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Unique;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class CreateJobDepartmentRequest extends FormRequest
{
    use HasFluentRules;

    public Company $company;

    public function authorize(CompanyContext $context): bool
    {
        $this->company = $context->require(CompanyAccess::COMPANY_MANAGE);

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => FluentRule::string()->required()->min(2)->max(120)
                ->unique('job_form_departments', 'name', fn (Unique $rule) => $rule->where('company_id', $this->company->id)),
        ];
    }
}
