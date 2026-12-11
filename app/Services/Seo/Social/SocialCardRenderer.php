<?php

namespace App\Services\Seo\Social;

use GdImage;

final class SocialCardRenderer
{
    public function available(): bool
    {
        return function_exists('imagettftext') && function_exists('imagepng') && is_readable($this->font());
    }

    public function png(SocialCard $card): ?string
    {
        $font = $this->font();
        $canvas = imagecreatetruecolor(SocialCard::WIDTH, SocialCard::HEIGHT);
        if (! $canvas instanceof GdImage) {
            return null;
        }

        [$accent, $decoration] = match ($card->template) {
            'job' => [0x93C5FD, 0x172B53],
            'company' => [0x5EEAD4, 0x123748],
            'taxonomy' => [0xC4B5FD, 0x282354],
            'geography' => [0xFCD34D, 0x332B37],
        };
        imagefill($canvas, 0, 0, 0x0F172A);
        imagefilledellipse($canvas, 1112, 568, 520, 520, $decoration);
        imageellipse($canvas, 1112, 568, 460, 460, $accent);
        imagefilledrectangle($canvas, 70, 165, 121, 171, $accent);

        $logoPath = public_path('pwa/icon-512.png');
        $logo = is_readable($logoPath) ? @imagecreatefrompng($logoPath) : false;
        if ($logo instanceof GdImage) {
            imagecopyresampled($canvas, $logo, 70, 58, 0, 0, 52, 52, imagesx($logo), imagesy($logo));
        }
        $this->text($canvas, $font, 25, $logo ? 143 : 70, 95, 0xF1F5F9, $card->brand);
        $this->text($canvas, $font, 22, 70, 218, $accent, $card->section);
        foreach ($this->lines($font, $card->heading, 46, 1010, 3) as $index => $line) {
            $this->text($canvas, $font, 46, 70, 301 + $index * 71, 0xFFFFFF, $line);
        }
        $this->text($canvas, $font, 23, 70, 530, 0xE2E8F0, $this->fit($font, $card->subtitle, 23, 1000));
        $this->text($canvas, $font, 22, 70, 575, $accent, $this->fit($font, $card->salary, 22, 1000));

        ob_start();
        try {
            return imagepng($canvas) ? (ob_get_contents() ?: null) : null;
        } finally {
            ob_end_clean();
        }
    }

    private function font(): string
    {
        return resource_path('fonts/seo/MedeoSans-Regular.ttf');
    }

    private function text(GdImage $canvas, string $font, int $size, int $x, int $y, int $color, string $text): void
    {
        if ($text !== '') {
            imagettftext($canvas, $size, 0, $x, $y, $color, $font, $text);
        }
    }

    /** @return list<string> */
    private function lines(string $font, string $text, int $size, int $width, int $limit): array
    {
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = trim($line.' '.$word);
            if ($this->width($font, $candidate, $size) <= $width) {
                $line = $candidate;

                continue;
            }
            if (count($lines) === $limit - 1) {
                return [...$lines, $this->fit($font, $candidate.' …', $size, $width)];
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            $line = $this->fit($font, $word, $size, $width);
        }

        return [...$lines, $line];
    }

    private function fit(string $font, string $text, int $size, int $width): string
    {
        if ($this->width($font, $text, $size) <= $width) {
            return $text;
        }
        $length = grapheme_strlen($text);
        do {
            $fitted = rtrim(grapheme_substr($text, 0, --$length)).'…';
        } while ($length > 0 && $this->width($font, $fitted, $size) > $width);

        return $fitted;
    }

    private function width(string $font, string $text, int $size): int
    {
        $bounds = imagettfbbox($size, 0, $font, $text);

        return is_array($bounds) ? max($bounds[0], $bounds[2], $bounds[4], $bounds[6]) - min($bounds[0], $bounds[2], $bounds[4], $bounds[6]) : 0;
    }
}
