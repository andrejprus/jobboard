<?php

namespace App\Http\Responses;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ImageVariant
{
    public static function publicFile(string $path, string $mime, int $originalWidth, ?int $width): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $variant = $width !== null && $width < $originalWidth ? self::webp($path, $width) : null;

        return ($variant ?? $disk->response($path, headers: [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]))->setPublic()->setMaxAge(86400);
    }

    public static function webp(string $path, int $width): ?StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        if (! function_exists('imagewebp')) {
            return null;
        }
        $source = $disk->path($path);
        $metadata = @getimagesize($source);
        if ($metadata === false || $metadata[0] * $metadata[1] > 20_000_000) {
            return null;
        }

        $image = match ($metadata[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => @imagecreatefromwebp($source),
            default => false,
        };
        if (! $image instanceof GdImage) {
            return null;
        }

        if ($metadata[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($source)['Orientation'] ?? 1);
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($image, in_array($orientation, [2, 5, 7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
            }
            $rotation = match ($orientation) {
                3 => 180,
                5, 8 => 90,
                6, 7 => -90,
                default => 0,
            };
            if ($rotation !== 0) {
                $image = imagerotate($image, $rotation, 0) ?: $image;
            }
        }

        $width = min($width, imagesx($image));
        $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
        $variant = imagecreatetruecolor($width, $height);
        abort_unless($variant instanceof GdImage, 503);
        imagealphablending($variant, false);
        imagesavealpha($variant, true);
        imagecopyresampled($variant, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return response()->stream(static function () use ($variant): void {
            imagewebp($variant, null, 82);
        }, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
