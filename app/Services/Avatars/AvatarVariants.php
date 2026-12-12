<?php

namespace App\Services\Avatars;

use App\Models\Avatars\AvatarAsset;
use App\Support\Integrations\WebpImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class AvatarVariants
{
    /** A catalog derivative is never accessed until the caller has authorized and verified its original. */
    public static function path(AvatarAsset $asset, int $width): ?string
    {
        if ($width >= $asset->width && $asset->mime === 'image/webp') {
            return null;
        }

        $width = min($asset->width, $width);
        $disk = Storage::disk('local');
        $directory = self::directory($asset).'/'.$width.'-'.WebpImage::QUALITY;
        foreach ($disk->files($directory) as $path) {
            $local = $disk->path($path);
            if (! is_link($local) && is_file($local) && basename($path) === hash_file('sha256', $local).'.webp') {
                return $path;
            }
        }

        $bytes = WebpImage::webpBytes($asset->path, $width);
        if ($bytes === null) {
            return null;
        }

        $path = $directory.'/'.hash('sha256', $bytes).'.webp';
        $temporary = 'avatars/staging/'.Str::uuid().'.webp';
        try {
            return $disk->put($temporary, $bytes) && $disk->move($temporary, $path) ? $path : null;
        } finally {
            $disk->delete($temporary);
        }
    }

    public static function forget(AvatarAsset $asset): void
    {
        Storage::disk('local')->deleteDirectory(self::directory($asset));
    }

    private static function directory(AvatarAsset $asset): string
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $asset->sha256) === 1, 404);

        return 'avatars/variants/'.$asset->sha256;
    }
}
