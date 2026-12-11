<?php

namespace App\Http\Requests\Localization;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Models\Localization\ManagedLocale;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SearchTerminologyMemoryRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'target_locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN)->exists(ManagedLocale::class, 'code'),
            'source_text' => FluentRule::string()->required()->max(10000),
            'domain' => FluentRule::enum(TranslationDomain::class)->nullable(),
            'include_similar' => FluentRule::boolean()->sometimes(),
        ];
    }
}
