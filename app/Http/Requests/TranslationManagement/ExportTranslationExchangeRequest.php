<?php

namespace App\Http\Requests\TranslationManagement;

use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ExportTranslationExchangeRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'format' => FluentRule::enum(TranslationExchangeFormat::class)->required(),
            'group' => Fields::text(64)->sometimes()->required()->regex('/\A[a-zA-Z0-9_-]+\z/'),
        ];
    }
}
