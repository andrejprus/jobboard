<?php

namespace App\Http\Requests\Localization;

use App\Enums\Localization\LocaleDirection;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveManagedLanguageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => FluentRule::string()->required()->max(80),
            'active' => FluentRule::boolean()->required(),
            'is_default' => FluentRule::boolean()->sometimes(),
            'native_name' => FluentRule::string()->sometimes()->nullable()->max(80),
            'direction' => FluentRule::enum(LocaleDirection::class)->sometimes()->nullable(),
            'fallback_locale' => FluentRule::string()->sometimes()->nullable()->max(ManagedLanguage::MAX_CODE_LENGTH)
                ->regex('/\A'.ManagedLanguage::CODE.'\z/'),
            'sort_order' => FluentRule::integer()->sometimes()->between(0, 10000),
            'is_required' => FluentRule::boolean()->sometimes(),
        ];
    }
}
