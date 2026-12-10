<?php

namespace App\Http\Requests\TranslationManagement;

use App\Services\TranslationManagement\Providers\ProviderCredentialStore;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ProviderSettingsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'enabled' => FluentRule::boolean()->required(),
            'password' => FluentRule::string()->nullable()->max(ProviderCredentialStore::MAX_KEY_LENGTH)->regex(ProviderCredentialStore::KEY_PATTERN),
        ];
    }

    public function attributes(): array
    {
        return ['password' => __('translations.fields.provider_password')];
    }
}
