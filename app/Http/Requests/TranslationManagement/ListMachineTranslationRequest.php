<?php

namespace App\Http\Requests\TranslationManagement;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ListMachineTranslationRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'locale' => FluentRule::string()->sometimes()->required()->regex(Fields::LOCALE_PATTERN),
        ];
    }
}
