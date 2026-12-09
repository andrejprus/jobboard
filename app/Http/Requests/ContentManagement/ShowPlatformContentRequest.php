<?php

namespace App\Http\Requests\ContentManagement;

use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ShowPlatformContentRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->sometimes()->regex('/^'.ManagedLanguage::CODE.'$/'),
            'include' => FluentRule::field()->missing(),
        ];
    }
}
