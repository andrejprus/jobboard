<?php

namespace App\Http\Requests\Settings;

use App\Services\Settings\CandidatePrivacy;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateCandidatePrivacyRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('settings.own') ?? false;
    }

    public function rules(): array
    {
        return CandidatePrivacy::rules();
    }
}
