<?php

namespace App\Http\Responses;

use App\Models\Avatars\AvatarAsset;
use App\Services\Avatars\AvatarVariants;
use App\Services\Avatars\ProfileAvatarPath;
use App\Services\Integrations\CareerFileStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AvatarImage
{
    public static function forProfile(array $asset, ?int $width): StreamedResponse
    {
        if (isset($asset['catalog'])) {
            return self::respond($asset['catalog'], $width);
        }

        $path = ProfileAvatarPath::existing($asset['path'] ?? null);
        abort_unless($path !== null && CareerFileStorage::inlineImagePath($asset) === $path, 404);
        $variant = $width === null ? null : ImageVariant::webp($path, $width);
        $response = $variant ?? CareerFileStorage::read($asset, inline: true);
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');

        return $response;
    }

    public static function respond(AvatarAsset $asset, ?int $width): StreamedResponse
    {
        abort_unless($asset->assignable, 404);

        return self::preview($asset, $width);
    }

    public static function preview(AvatarAsset $asset, ?int $width): StreamedResponse
    {
        abort_unless($asset->verified(), 404);
        $variant = $width === null ? null : AvatarVariants::path($asset, $width);

        return $variant === null ? PrivateFileResponse::inline($asset->path, $asset->mime)
            : PrivateFileResponse::inline($variant, 'image/webp');
    }
}
