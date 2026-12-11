<?php

namespace App\Http\Requests\Settings;

use App\Actions\Settings\Datasets\SettingsDatasetPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SyncSystemDatasetRequest extends FormRequest
{
    use HasFluentRules;

    protected function prepareForValidation(): void
    {
        abort_unless($this->route('dataset') === SettingsDatasetPlan::CODE, 404);
    }

    public function validationData(): array
    {
        return $this->isJson() ? $this->json()->all() : $this->request->all();
    }

    public function rules(): array
    {
        return ['revision' => FluentRule::string()->bail()->required()->regex('/\A[a-f0-9]{64}\z/')];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if (array_diff_key($validator->getData(), ['revision' => true]) !== []) {
                $validator->errors()->add('request', __('platform_datasets.invalid_request'));
            }
        }];
    }
}
