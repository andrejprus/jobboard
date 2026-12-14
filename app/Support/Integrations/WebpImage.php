<?php

namespace App\Support\Integrations;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final readonly class WebpImage
{
    public const QUALITY = 80;

    private function __construct(public string $bytes, public int $width, public int $height) {}

    public static function fromUpload(UploadedFile $file, string $field = 'image', int $maxPixels = 24_000_000): self
    {
        abort_unless(function_exists('imagewebp'), 503, __('errors.document_store_failed'));
        $path = $file->getPathname();
        $metadata = @getimagesize($path);
        $attribute = __('avatar_media.image');
        if ($metadata === false || $maxPixels < $metadata[0] * $metadata[1]) {
            throw ValidationException::withMessages([$field => __('validation.dimensions', ['attribute' => $attribute])]);
        }

        $image = match ($metadata[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages([$field => __('validation.image', ['attribute' => $attribute])]);
        }
        if ($metadata[2] === IMAGETYPE_JPEG) {
            $image = self::orientJpeg($image, $path);
        }
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        ob_start();
        try {
            $written = imagewebp($image, null, self::QUALITY);
            $bytes = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        abort_unless($written && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP', 503, __('errors.document_store_failed'));

        return new self($bytes, imagesx($image), imagesy($image));
    }

    public static function orientJpeg(GdImage $image, string $path): GdImage
    {
        $orientation = function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $rotation = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        return $rotation === 0 ? $image : (imagerotate($image, $rotation, 0) ?: $image);
    }

    /** The caller authorizes the source file before requesting a derivative. */
    public static function webpBytes(string $path, int $width): ?string
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return self::encodeFile($disk->path($path), $width);
    }

    /** Local originals only. Request paths must be authorized and resolved through Storage first. */
    public static function encodeFile(string $source, int $width): ?string
    {
        if ($width < 1 || ! function_exists('imagewebp')) {
            return null;
        }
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

        if ($metadata[2] === IMAGETYPE_JPEG) {
            $image = self::orientJpeg($image, $source);
        }

        $width = min($width, imagesx($image));
        $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
        $variant = imagecreatetruecolor($width, $height);
        abort_unless($variant instanceof GdImage, 503);
        imagealphablending($variant, false);
        imagesavealpha($variant, true);
        imagecopyresampled($variant, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        try {
            $bytes = imagewebp($variant, null, self::QUALITY) ? ob_get_contents() : false;
        } finally {
            ob_end_clean();
        }

        if (! is_string($bytes) || ! str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WEBP') {
            return null;
        }

        $size = @getimagesizefromstring($bytes);

        return $size !== false && $size[0] === $width && $size[1] === $height ? $bytes : null;
    }
}
