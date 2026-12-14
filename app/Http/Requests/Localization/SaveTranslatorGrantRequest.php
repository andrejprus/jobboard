<?php

namespace App\Http\Requests\Localization;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Models\Localization\ManagedLocale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\Rules\ArrayRule;

final class SaveTranslatorGrantRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locales' => self::managedLocales(),
            'locales.*' => FluentRule::string()->required()->distinct(),
            'domains' => FluentRule::list()->present()->max(count(TranslationDomain::cases()))->each(
                FluentRule::enum(TranslationDomain::class)->required()->distinct()
            ),
        ];
    }

    private static function managedLocales(): ArrayRule
    {
        // Check the entire list in one query, including grants for inactive languages.
        return FluentRule::list()->present()->rule(Rule::exists(ManagedLocale::class, 'code'));
    }
}
