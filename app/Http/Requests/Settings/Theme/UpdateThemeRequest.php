<?php

namespace App\Http\Requests\Settings\Theme;

use App\Support\Settings\Theme\ThemePalette;
use App\Support\Settings\Theme\ThemeTypography;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateThemeRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $colors = [];
        foreach (ThemePalette::EDITABLE as $role) {
            $colors[$role] = FluentRule::string()->required()->regex(ThemePalette::HEX_PATTERN);
        }
        $typography = [];
        foreach (array_keys(ThemeTypography::FONTS) as $role) {
            $size = FluentRule::integer(strict: true)->between(ThemeTypography::MIN, ThemeTypography::MAX);
            $typography[$role] = in_array($role, ThemeTypography::REQUIRED_DRAFT_FIELDS, true)
                ? $size->requiredWith('typography')
                : $size->sometimes()->required();
        }

        return [
            'revision' => FluentRule::integer()->required()->min(1),
            'tokens' => FluentRule::array(ThemePalette::EDITABLE)->required()->max(count(ThemePalette::EDITABLE))
                ->children($colors),
            'typography' => FluentRule::array(array_keys(ThemeTypography::FONTS))->sometimes()->required()->children($typography),
        ];
    }

    public function attributes(): array
    {
        $attributes = ['revision' => __('platform_theme.revision'), 'tokens' => __('platform_theme.colors_label')];
        foreach (ThemePalette::EDITABLE as $role) {
            $attributes['tokens.'.$role] = __('platform_theme.colors.'.$role);
        }
        $attributes['typography'] = __('platform_theme.typography.title');
        foreach (array_keys(ThemeTypography::FONTS) as $role) {
            $attributes['typography.'.$role] = __('platform_theme.typography.'.$role);
        }

        return $attributes;
    }
}
