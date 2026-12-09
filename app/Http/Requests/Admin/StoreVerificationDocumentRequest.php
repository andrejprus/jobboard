<?php

namespace App\Http\Requests\Admin;

use App\Models\Company;
use App\Models\User;
use App\Support\Companies\CompanyAccess;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreVerificationDocumentRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        $actor = $this->user();
        $company = $this->route('company');

        return $actor instanceof User && $company instanceof Company
            && CompanyAccess::allows($actor, $company, CompanyAccess::COMPANY_MANAGE);
    }

    public function rules(): array
    {
        return [
            'document' => FluentRule::file()->required()->mimes('pdf', 'png', 'jpg', 'jpeg')
                ->extensions('pdf', 'png', 'jpg', 'jpeg')->max(8192),
        ];
    }
}
