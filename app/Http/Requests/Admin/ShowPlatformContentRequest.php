<?php

namespace App\Http\Requests\Admin;

use App\Support\Admin\ManagedLanguage;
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
        ];
    }
}
