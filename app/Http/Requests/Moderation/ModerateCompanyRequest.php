<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Companies\CompanyReviewAction;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyVerificationStatus;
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
            'verification_status' => FluentRule::field()->requiredIf('action', 'review')
                ->rule('prohibited_unless:action,review')->enum(CompanyVerificationStatus::class),
            'publishing_restricted' => FluentRule::boolean()->requiredIf('action', 'review')
                ->rule('prohibited_unless:action,review'),
            'note' => FluentRule::string()
                ->nullable()
                ->max(1000)
                ->requiredWith('company_status')
                ->requiredIf('verification_status', 'rejected', 'documents_requested', 'revoked', 'additional_information_required')
                ->rule('required_if:publishing_restricted,true,1')
                ->requiredIf('action', 'reject', 'request_documents', 'restrict'),
        ];
    }
}
