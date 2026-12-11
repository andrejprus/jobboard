<?php

namespace App\Http\Requests\Settings\Theme;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class RestoreThemeRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'revision' => FluentRule::integer()->required()->min(1),
            'publication_id' => FluentRule::integer()->required()->min(1),
        ];
    }

    public function attributes(): array
    {
        return [
            'revision' => __('platform_theme.revision'),
            'publication_id' => __('platform_theme.publication_label'),
        ];
    }
}
