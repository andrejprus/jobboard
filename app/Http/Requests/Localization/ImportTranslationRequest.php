<?php

namespace App\Http\Requests\Localization;

use App\Rules\Fields;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ImportTranslationRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'entries' => FluentRule::array()->present()->max(2000)->each(FluentRule::string()->required()->max(2000)),
            'version' => Fields::id()->sometimes(),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (array_keys($validator->validated()['entries']) as $key) {
                if (! ManagedLanguage::validTranslationKey($key)) {
                    $validator->errors()->add('entries', __('admin_validation.dotted_translation_keys'));

                    return;
                }
            }
        }];
    }
}
