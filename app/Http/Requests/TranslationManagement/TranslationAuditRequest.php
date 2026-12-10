<?php

namespace App\Http\Requests\TranslationManagement;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class TranslationAuditRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'domain' => FluentRule::enum(TranslationDomain::class)->nullable(),
        ];
    }
}
