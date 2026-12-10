<?php

namespace App\Http\Requests\TranslationManagement;

use App\Data\TranslationManagement\TranslationImportData;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationQuality;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ImportTranslationDraftsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'entries' => FluentRule::array()->required()->between(1, TranslationQuality::MAX_IMPORT_ENTRIES)
                ->each(Fields::text(TranslationQuality::MAX_TEXT_LENGTH)->required()),
            'dry_run' => FluentRule::boolean()->required(),
        ];
    }

    public function payload(): TranslationImportData
    {
        return new TranslationImportData($this->validated('locale'), $this->validated('entries'), $this->safe()->boolean('dry_run'));
    }
}
