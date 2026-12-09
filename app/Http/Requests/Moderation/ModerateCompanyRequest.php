<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Companies\CompanyReviewAction;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ModerateCompanyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'action' => FluentRule::field()->required()->in(array_column(CompanyReviewAction::cases(), 'value')),
            'note' => FluentRule::string()->requiredIf('action', 'reject', 'request_documents', 'restrict')->nullable()->max(1000),
        ];
    }
}
