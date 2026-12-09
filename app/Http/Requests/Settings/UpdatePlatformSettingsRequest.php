<?php

namespace App\Http\Requests\Settings;

use App\Models\Settings\PlatformSetting;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdatePlatformSettingsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return PlatformSetting::schema()->rules();
    }
}
