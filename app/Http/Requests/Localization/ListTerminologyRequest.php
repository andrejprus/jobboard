<?php

namespace App\Http\Requests\Localization;

use App\Http\Requests\Support\PageRequest;
use App\Models\Localization\ManagedLocale;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ListTerminologyRequest extends PageRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'target_locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN)->exists(ManagedLocale::class, 'code'),
            'source_locale' => FluentRule::string()->nullable()->regex(Fields::LOCALE_PATTERN)->exists(ManagedLocale::class, 'code'),
            'q' => FluentRule::string()->nullable()->max(200),
            'source_key' => FluentRule::string()->nullable()->max(200),
        ];
    }
}
