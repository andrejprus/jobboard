<?php

namespace App\Http\Responses;

use App\Support\Integrations\WebpImage;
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
        $bytes = WebpImage::webpBytes($path, $width);
        if ($bytes === null) {
            return null;
        }

        return response()->stream(static function () use ($bytes): void {
            echo $bytes;
        }, headers: [
            'Content-Type' => 'image/webp',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
