<?php

namespace App\Http\Requests\Settings;

use App\Enums\Identity\Cabinet;
use App\Models\Settings\UserSetting;
use App\Services\Settings\AccountSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateCandidateSettingsRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('settings.own') ?? false;
    }

    public function rules(): array
    {
        return Arr::only(UserSetting::schema(Cabinet::Candidate)->rules(), AccountSettings::CANDIDATE_FIELDS);
    }
}
