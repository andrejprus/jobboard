<?php

namespace App\Http\Requests\TranslationManagement;

use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationQuality;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class DictionaryTranslationDraftRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'text' => Fields::text($this->route('field')->textLimit())->required(),
            'expected_revision' => FluentRule::integer()->required()->min(0),
            'comment' => Fields::text(TranslationQuality::MAX_COMMENT_LENGTH)->nullable(),
        ];
    }
}
