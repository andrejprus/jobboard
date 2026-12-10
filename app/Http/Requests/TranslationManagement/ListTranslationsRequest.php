<?php

namespace App\Http\Requests\TranslationManagement;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ListTranslationsRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'q' => Fields::text(160)->nullable(),
            'domain' => FluentRule::enum(TranslationDomain::class)->nullable(),
            'group' => Fields::text(64)->nullable()->regex('/\A[a-zA-Z0-9_-]+\z/'),
            'status' => FluentRule::enum(TranslationStatus::class)->nullable(),
            'per_page' => Fields::perPage()->sometimes(),
        ];
    }
}
