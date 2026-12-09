<?php

namespace App\Http\Requests\Employer;

use App\Models\UserSetting;
use App\Support\Cabinets\Cabinet;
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
