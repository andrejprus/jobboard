<?php

namespace App\Http\Requests\Localization;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ShowTranslationVersionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'version' => Fields::id()->sometimes(),
            'include' => FluentRule::field()->missing(),
        ];
    }
}
