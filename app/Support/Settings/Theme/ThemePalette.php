<?php

namespace App\Support\Settings\Theme;

final class ThemePalette
{
    public const EDITABLE = [
        'primary', 'primary-hover', 'primary-active', 'on-primary',
        'canvas', 'surface', 'surface-muted',
        'text', 'text-secondary', 'text-muted', 'input-border',
    ];

    public const HEX_PATTERN = '/\A#[0-9a-fA-F]{6}\z/';

    public const INITIAL_DATASET = 'data/design/light-theme.json';

    /** @param array<string, string> $colors */
    private function __construct(private readonly array $colors, public readonly ThemeTypography $typography) {}

    /** @param array<string, mixed> $tokens */
    public static function resolve(array $tokens = []): self
    {
        $colors = self::defaults();
        foreach (self::EDITABLE as $role) {
            $value = $tokens[$role] ?? null;
            if (is_string($value) && preg_match(self::HEX_PATTERN, $value) === 1) {
                $colors[$role] = strtoupper($value);
            }
        }

        return new self($colors, ThemeTypography::resolve($tokens['typography'] ?? null));
    }

    public function withTypography(ThemeTypography $typography): self
    {
        return new self($this->colors, $typography);
    }

    /** @return array<string, string> */
    private static function defaults(): array
    {
        static $defaultColors = null;

        return $defaultColors ??= json_decode(
            file_get_contents(database_path(self::INITIAL_DATASET)),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public function color(string $role): string
    {
        return $this->colors[$role];
    }

    /** @return array<string, string> */
    public function tokens(): array
    {
        return array_intersect_key($this->colors, array_flip(self::EDITABLE));
    }

    /** @return array<string, string|array{page_heading: int, section_heading: int, card_heading: int, body_text: int}> */
    public function storage(): array
    {
        return [...$this->tokens(), 'typography' => $this->typography->values()];
    }

    public function css(): string
    {
        $css = 'html[data-theme="light"] {'."\n";
        foreach ($this->tokens() as $role => $value) {
            $css .= "  --ui-color-{$role}: {$value};\n";
        }

        return $css.$this->typography->css()."}\n";
    }
}
