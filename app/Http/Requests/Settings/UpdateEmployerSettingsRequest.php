<?php

namespace App\Http\Requests\Settings;

use App\Models\Settings\UserSetting;
use App\Enums\Identity\Cabinet;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateEmployerSettingsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return UserSetting::schema(Cabinet::Employer)->rules();
    }
}
