<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Companies\CompanyReviewAction;
use App\Enums\Companies\CompanyStatus;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ModerateCompanyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'action' => FluentRule::field()
                ->requiredWithout('company_status')
                ->prohibits('company_status')
                ->enum(CompanyReviewAction::class),
            'company_status' => FluentRule::field()
                ->sometimes()
                ->required()
                ->enum(CompanyStatus::class),
            'note' => FluentRule::string()
                ->nullable()
                ->max(1000)
                ->requiredWith('company_status')
                ->requiredIf('action', 'reject', 'request_documents', 'restrict'),
        ];
    }
}
