<?php

namespace App\Support\Settings\Theme;

final readonly class ThemeTypography
{
    public const MIN = 100;

    public const MAX = 125;

    public const FONTS = [
        'page_heading' => '--ui-font-page',
        'section_heading' => '--ui-font-section',
        'card_heading' => '--ui-font-card',
        'body_text' => '--ui-font-body',
    ];

    public const REQUIRED_DRAFT_FIELDS = ['page_heading', 'section_heading'];

    /** @param array{page_heading: int, section_heading: int, card_heading: int, body_text: int} $percentages */
    private function __construct(private array $percentages) {}

    public static function resolve(mixed $values = null): self
    {
        return new self([
            'page_heading' => self::percentage($values, 'page_heading'),
            'section_heading' => self::percentage($values, 'section_heading'),
            'card_heading' => self::percentage($values, 'card_heading'),
            'body_text' => self::percentage($values, 'body_text'),
        ]);
    }

    /** @param array{page_heading?: int, section_heading?: int, card_heading?: int, body_text?: int} $overrides */
    public function withOverrides(array $overrides): self
    {
        return self::resolve([...$this->percentages, ...$overrides]);
    }

    private static function percentage(mixed $values, string $key): int
    {
        $value = is_array($values) ? ($values[$key] ?? null) : null;

        return is_int($value) && $value >= self::MIN && $value <= self::MAX ? $value : self::MIN;
    }

    /** @return array{page_heading: int, section_heading: int, card_heading: int, body_text: int} */
    public function values(): array
    {
        return $this->percentages;
    }

    public function css(): string
    {
        $css = '';
        foreach (self::FONTS as $key => $property) {
            $percentage = $this->percentages[$key];
            if ($percentage !== self::MIN) {
                $css .= sprintf('  %s: calc(var(%s-default) * %.2F);', $property, $property, $percentage / 100)."\n";
            }
        }

        return $css;
    }
}
