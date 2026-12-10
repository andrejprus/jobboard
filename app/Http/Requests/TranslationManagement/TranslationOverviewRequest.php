<?php

namespace App\Http\Requests\TranslationManagement;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class TranslationOverviewRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->sometimes()->required()->regex(Fields::LOCALE_PATTERN),
        ];
    }
}
