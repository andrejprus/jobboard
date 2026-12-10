<?php

namespace App\Http\Requests\TranslationManagement;

use App\Enums\TranslationManagement\TranslationTransition;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationQuality;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class DictionaryTranslationTransitionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'expected_revision' => FluentRule::integer()->required()->min(0),
            'restore_revision' => $this->route('transition') === TranslationTransition::Restore
                ? FluentRule::integer()->required()->min(1) : FluentRule::field()->missing(),
            'comment' => Fields::text(TranslationQuality::MAX_COMMENT_LENGTH)->nullable(),
        ];
    }
}
