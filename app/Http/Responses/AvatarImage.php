<?php

namespace App\Http\Responses;

use App\Models\Avatars\AvatarAsset;
use App\Services\Integrations\CareerFileStorage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AvatarImage
{
    public static function forProfile(array $asset, ?int $width): StreamedResponse
    {
        if (isset($asset['catalog'])) {
            return self::respond($asset['catalog'], $width);
        }

        $path = $width === null ? null : CareerFileStorage::inlineImagePath($asset);

        return ($path !== null && $width !== null ? ImageVariant::webp($path, $width) : null)
            ?? CareerFileStorage::read($asset, inline: true);
    }

    public static function respond(AvatarAsset $asset, ?int $width): StreamedResponse
    {
        abort_unless($asset->isAvailable() && in_array($asset->mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);
        $variant = $width === null ? null : ImageVariant::webp($asset->path, $width);

        return $variant ?? Storage::disk('local')->response($asset->path, 'avatar', [
            'Content-Type' => $asset->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
