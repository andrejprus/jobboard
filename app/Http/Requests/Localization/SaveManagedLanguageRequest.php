<?php

namespace App\Http\Requests\Localization;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveManagedLanguageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => FluentRule::string()->required()->max(80),
            'active' => FluentRule::boolean()->required(),
            'is_default' => FluentRule::boolean()->sometimes(),
        ];
    }
}
