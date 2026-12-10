<?php

namespace App\Http\Requests\TranslationManagement;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class TranslationHistoryRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'key' => Fields::text(160)->required(),
        ];
    }
}
