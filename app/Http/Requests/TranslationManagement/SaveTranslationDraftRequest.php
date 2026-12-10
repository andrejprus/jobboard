<?php

namespace App\Http\Requests\TranslationManagement;

use App\Data\TranslationManagement\TranslationDraftData;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationQuality;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveTranslationDraftRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'key' => Fields::text(160)->required(),
            'text' => Fields::text(TranslationQuality::MAX_TEXT_LENGTH)->required(),
            'expected_revision' => FluentRule::integer()->required()->min(0),
            'comment' => Fields::text(TranslationQuality::MAX_COMMENT_LENGTH)->nullable(),
        ];
    }

    public function payload(): TranslationDraftData
    {
        return new TranslationDraftData($this->validated('locale'), $this->validated('key'), $this->validated('text'),
            $this->safe()->integer('expected_revision'), $this->validated('comment'));
    }
}
