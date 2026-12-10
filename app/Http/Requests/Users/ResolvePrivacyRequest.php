<?php

namespace App\Http\Requests\Users;

use App\Enums\Users\PrivacyRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum as EnumRule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ResolvePrivacyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'status' => FluentRule::field()->required()->enum(PrivacyRequestStatus::class, fn (EnumRule $rule) => $rule->only(PrivacyRequestStatus::reviewDecisions())),
            'note' => FluentRule::string()->required()->max(1000),
        ];
    }
}
