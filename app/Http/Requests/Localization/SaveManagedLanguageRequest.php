<?php

namespace App\Http\Requests\Localization;

use App\Enums\Localization\LocaleDirection;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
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
            'labels' => FluentRule::array()->sometimes()->max(60)->each(FluentRule::string()->required()->max(80)),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (array_keys($validator->validated()['labels'] ?? []) as $locale) {
                if (! is_string($locale) || preg_match('/\A'.ManagedLanguage::CODE.'\z/', $locale) !== 1) {
                    $validator->errors()->add('labels', __('validation.array', ['attribute' => __('translations.fields.localized_names')]));

                    return;
                }
            }
        }];
    }
}
