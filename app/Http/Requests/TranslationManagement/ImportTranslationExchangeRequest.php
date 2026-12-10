<?php

namespace App\Http\Requests\TranslationManagement;

use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationExchange;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ImportTranslationExchangeRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $csv = $this->input('format') === TranslationExchangeFormat::Csv->value;

        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'format' => FluentRule::enum(TranslationExchangeFormat::class)->required(),
            'file' => FluentRule::file()->required()->max(TranslationExchange::MAX_INPUT_KIB),
            'dry_run' => FluentRule::boolean()->required(),
            'key_column' => $csv
                ? Fields::text(TranslationExchange::MAX_COLUMN_NAME_LENGTH)->nullable()->requiredWith('text_column')
                : FluentRule::field()->missing(),
            'text_column' => $csv
                ? Fields::text(TranslationExchange::MAX_COLUMN_NAME_LENGTH)->nullable()->requiredWith('key_column')->different('key_column')
                : FluentRule::field()->missing(),
        ];
    }
}
