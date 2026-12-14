<?php

namespace App\Support\Settings\Theme;

use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;

final class ThemeContrast
{
    private const SURFACES = ['canvas', 'surface', 'surface-muted'];

    private const TINTS = ['success-bg', 'warning-bg', 'danger-bg', 'info-bg'];

    /**
     * Contrast rules for editable colors. Derived focus, hover, disabled and
     * danger label use primary, surface-muted, text-muted and on-primary.
     */
    public function validate(ThemePalette $palette): void
    {
        $allSurfaces = [...self::SURFACES, ...self::TINTS];
        $requirements = [
            [['text', 'text-secondary', 'text-muted', 'info'], $allSurfaces, 4.5],
            [['primary', 'primary-active', 'success', 'warning', 'danger'], self::SURFACES, 4.5],
            [['primary-active'], self::TINTS, 4.5],
            [['on-primary'], ['primary', 'primary-hover', 'primary-active', 'danger', 'danger-hover'], 4.5],
            [['input-border', 'primary', 'primary-hover', 'primary-active', 'danger', 'danger-hover'], $allSurfaces, 3.0],
            [['success', 'warning', 'danger', 'info'], ['surface-muted'], 3.0],
        ];
        $errors = [];
        foreach ($requirements as [$foregrounds, $backgrounds, $minimum]) {
            foreach ($foregrounds as $foreground) {
                foreach ($backgrounds as $background) {
                    if ($this->ratio($palette->color($foreground), $palette->color($background)) < $minimum) {
                        $this->addErrors($errors, $foreground, $background, $minimum);
                    }
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param array<string, string> $errors */
    private function addErrors(array &$errors, string $foreground, string $background, float $minimum): void
    {
        foreach ([$foreground, $background] as $role) {
            if (in_array($role, ThemePalette::EDITABLE, true)) {
                $errors['tokens.'.$role] ??= Lang::string('platform_theme.contrast', [
                    'foreground' => __('platform_theme.colors.'.$foreground),
                    'background' => __('platform_theme.colors.'.$background),
                    'minimum' => (string) $minimum,
                ]);
            }
        }
    }

    private function ratio(string $foreground, string $background): float
    {
        $front = $this->luminance($foreground);
        $back = $this->luminance($background);

        return (max($front, $back) + 0.05) / (min($front, $back) + 0.05);
    }

    private function luminance(string $color): float
    {
        $channel = static function (string $hex): float {
            $value = hexdec($hex) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(substr($color, 1, 2))
            + 0.7152 * $channel(substr($color, 3, 2))
            + 0.0722 * $channel(substr($color, 5, 2));
    }
}
