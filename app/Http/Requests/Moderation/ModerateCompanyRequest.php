<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Companies\CompanyReviewAction;
use App\Enums\Companies\CompanyStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ModerateCompanyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'action' => ['required_without:company_status', 'prohibits:company_status', Rule::enum(CompanyReviewAction::class)],
            'company_status' => ['sometimes', 'required', Rule::enum(CompanyStatus::class)],
            'note' => ['nullable', 'string', 'max:1000', 'required_with:company_status', 'required_if:action,reject,request_documents,restrict'],
        ];
    }
}
