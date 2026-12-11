<?php

namespace App\Http\Requests\Settings\Theme;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class PublishThemeRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['revision' => FluentRule::integer()->required()->min(1)];
    }

    public function attributes(): array
    {
        return ['revision' => __('platform_theme.revision')];
    }
}
