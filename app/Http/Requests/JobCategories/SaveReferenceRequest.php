<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

abstract class SaveReferenceRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'labels' => FluentRule::array()->sometimes()->max(30)->each(FluentRule::string()->required()->max(150)),
            'description' => FluentRule::string()->nullable()->max(2000),
            'sort_order' => FluentRule::integer()->sometimes()->min(0)->max(100000),
            'parent_id' => Fields::id()->nullable(),
            'active' => FluentRule::boolean()->sometimes(),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $labels = $validator->validated()['labels'] ?? [];
            foreach (array_keys($labels) as $locale) {
                if (! preg_match('/^'.ManagedLanguage::CODE.'$/', (string) $locale)) {
                    $validator->errors()->add('labels', __('admin_validation.label_language_code'));

                    return;
                }
            }
        }];
    }
}
