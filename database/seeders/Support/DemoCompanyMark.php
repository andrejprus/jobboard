<?php

namespace Database\Seeders\Support;

use GdImage;

final class DemoCompanyMark
{
    /** The same fictional organisation always renders the same square mark. */
    public static function render(string $slug): string
    {
        $hash = hash('sha256', $slug, true);
        $palette = [[29, 78, 216], [15, 118, 110], [67, 56, 148], [154, 52, 18], [15, 85, 130], [15, 23, 42]];
        $image = imagecreatetruecolor(512, 512);
        $ink = imagecolorallocate($image, ...$palette[ord($hash[0]) % count($palette)]);
        $paper = imagecolorallocate($image, 248, 250, 252);
        $light = ord($hash[1]) % 4 === 0;
        [$bg, $fg] = $light ? [$paper, $ink] : [$ink, $paper];
        $accent = $light ? imagecolorallocate($image, 37, 99, 235) : imagecolorallocate($image, 147, 197, 253);
        imagefilledrectangle($image, 0, 0, 511, 511, $bg);
        $size = 122 + ord($hash[2]) % 40;
        $gap = 8 + ord($hash[3]) % 14;
        $angle = (ord($hash[4]) % 13) * M_PI / 24;
        $style = ord($hash[5]) % 10;
        if ($style === 0) {
            for ($i = 0; $i < 3; $i++) {
                $x = 256 - $size + $i * 104;
                $height = $size - 28 + $i * 78;
                imagefilledrectangle($image, $x, 390 - $height, $x + 104 - 2 * $gap, 390, $i === 0 ? $accent : $fg);
            }
        } elseif ($style === 1) {
            imagefilledellipse($image, 230, 279, 2 * $size, 2 * $size, $fg);
            imagefilledellipse($image, 230, 279, $size - $gap, $size - $gap, $bg);
            imagefilledellipse($image, 333, 169, $size + 2 * $gap, $size + 2 * $gap, $bg);
            imagefilledellipse($image, 333, 169, $size, $size, $accent);
        } elseif ($style === 2) {
            for ($i = 0; $i < 2; $i++) {
                $x = 256 - $size + $i * ($size - $gap);
                imagefilledpolygon($image, [$x, 114, $x + 92, 114, $x + $size + 28, 256,
                    $x + 92, 398, $x, 398, $x + $size - 64, 256], $i === 0 ? $accent : $fg);
            }
        } elseif ($style === 3) {
            for ($i = 0; $i < 4; $i++) {
                $x = ($i & 1) ? 256 + $gap : 256 - $size;
                $y = ($i & 2) ? 256 + $gap : 256 - $size;
                $width = $size - $gap;
                if ($i === 1) {
                    imagefilledellipse($image, $x + intdiv($width, 2), $y + intdiv($width, 2), $width, $width, $accent);
                } else {
                    imagefilledrectangle($image, $x, $y, $x + $width, $y + $width, $fg);
                }
            }
        } elseif ($style === 4) {
            imagefilledpolygon($image, [70, 368, 216, 104, 363, 368], $fg);
            imagefilledpolygon($image, [188, 392, 330, 392 - $size - 4 * $gap, 472, 392], $bg);
            imagefilledpolygon($image, [208 + $gap, 392, 330, 432 - $size - 4 * $gap, 452 - $gap, 392], $accent);
        } elseif ($style === 5) {
            for ($i = 0; $i < 3; $i++) {
                $y = 232 + 63 * (2 - $i);
                $points = [256, $y - 74, 256 + $size, $y, 256, $y + 74, 256 - $size, $y];
                imagefilledpolygon($image, $points, $i === 2 ? $fg : $accent);
                imagesetthickness($image, $gap);
                imagepolygon($image, $points, $bg);
            }
        } elseif ($style === 6) {
            self::polygon($image, $size + 19, 6, $angle, $fg);
            self::polygon($image, $size - 44, 6, $angle, $bg);
            self::polygon($image, 54 - $gap, 6, $angle, $accent);
        } elseif ($style === 7) {
            $count = ord($hash[6]) % 3 + 5;
            for ($i = 0; $i < $count; $i++) {
                $theta = $angle + $i * 2 * M_PI / $count;
                $x = (int) round(256 + 109 * cos($theta));
                $y = (int) round(256 + 109 * sin($theta));
                $d = min(142, $size - $gap);
                imagefilledellipse($image, $x, $y, $d, $d, $i % 2 ? $accent : $fg);
            }
            imagefilledellipse($image, 256, 256, 144, 144, $bg);
        } elseif ($style === 8) {
            imagefilledellipse($image, 256, 247, 2 * $size, 2 * $size, $fg);
            imagefilledrectangle($image, 256 - $size, 247, 256 + $size, 391, $fg);
            imagefilledellipse($image, 256, 247, $size, $size, $bg);
            imagefilledrectangle($image, 256 - intdiv($size, 2), 247, 256 + intdiv($size, 2), 392, $bg);
            imagefilledellipse($image, 256, 340, 92 - $gap, 92 - $gap, $accent);
        } else {
            for ($i = 0; $i < 3; $i++) {
                $x = 78 + 102 * $i;
                imagefilledpolygon($image, [$x, 256 + $size, $x + 84 - $gap, 256 + $size, $x + 169 - $gap, 256 - $size, $x + 85, 256 - $size], $i === 2 ? $accent : $fg);
            }
        }
        ob_start();
        imagewebp($image, null, 92);

        return (string) ob_get_clean();
    }

    private static function polygon(GdImage $image, int $radius, int $sides, float $offset, int $color): void
    {
        $points = [];
        for ($i = 0; $i < $sides; $i++) {
            $points[] = (int) round(256 + $radius * cos($offset + 2 * M_PI * $i / $sides));
            $points[] = (int) round(256 + $radius * sin($offset + 2 * M_PI * $i / $sides));
        }
        imagefilledpolygon($image, $points, $color);
    }
}
