<?php

namespace App\Services\Avatars;

use Illuminate\Support\Facades\Storage;

final class ProfileAvatarPath
{
    public static function existing(mixed $path): ?string
    {
        if (! is_string($path) || ! str_starts_with($path, 'career-avatars/')
            || preg_match('/[\\\\\x00-\x1f]/', $path) || array_intersect(['', '.', '..'], explode('/', $path)) !== []) {
            return null;
        }

        $local = Storage::disk('local')->path($path);

        return ! is_link($local) && is_file($local) ? $path : null;
    }
}
