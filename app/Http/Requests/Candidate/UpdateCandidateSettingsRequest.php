<?php

namespace App\Http\Requests\Candidate;

use App\Models\UserSetting;
use App\Support\Cabinets\Cabinet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateCandidateSettingsRequest extends FormRequest
{
    use HasFluentRules;

    public const FIELDS = ['notify_application_updates', 'notify_messages'];

    public function authorize(): bool
    {
        return $this->user()?->can('settings.own') ?? false;
    }

    public function rules(): array
    {
        return Arr::only(UserSetting::schema(Cabinet::Candidate)->rules(), self::FIELDS);
    }
}
