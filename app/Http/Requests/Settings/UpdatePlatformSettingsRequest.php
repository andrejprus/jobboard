<?php

namespace App\Http\Requests\Settings;

use App\Models\Settings\PlatformSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdatePlatformSettingsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return PlatformSetting::schema()->rules();
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $schema = PlatformSetting::schema();
                foreach (array_keys($this->all()) as $key) {
                    if (is_string($key) && str_starts_with($key, 'ui_') && ! $schema->has($key)) {
                        $validator->addFailure($key, 'Prohibited');
                    }
                }
            },
        ];
    }
}
