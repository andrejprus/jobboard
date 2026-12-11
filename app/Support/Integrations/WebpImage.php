<?php

namespace App\Support\Integrations;

use GdImage;
use Illuminate\Http\UploadedFile;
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
}
