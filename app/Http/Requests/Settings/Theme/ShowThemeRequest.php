<?php

namespace App\Http\Requests\Settings\Theme;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ShowThemeRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['history_page' => FluentRule::integer()->sometimes()->between(1, 1000000)];
    }

    public function attributes(): array
    {
        return ['history_page' => __('platform_theme.history')];
    }
}
