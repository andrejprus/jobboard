<?php

namespace App\Actions\Avatars\Admin;

use App\Exceptions\ApiProblem;
use App\Models\Avatars\AvatarAsset;
use App\Support\Integrations\WebpImage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class UploadAvatarAsset
{
    public function __invoke(UploadedFile $file): AvatarAsset
    {
        $image = WebpImage::fromUpload($file);
        $sha = hash('sha256', $image->bytes);
        $incomingSha = hash_file('sha256', $file->getPathname());
        ApiProblem::when(AvatarAsset::query()->whereIn('sha256', array_filter([$sha, $incomingSha]))->exists(), 409, 'avatar_media.duplicate');

        $disk = Storage::disk('local');
        $path = 'avatars/uploaded/'.Str::uuid().'.webp';
        ApiProblem::unless($disk->put($path, $image->bytes), 503, 'avatar_media.write_failed');

        try {
            return AvatarAsset::query()->create([
                'source' => 'uploaded',
                'key' => $sha,
                'name' => Str::limit(mb_scrub($file->getClientOriginalName(), 'UTF-8'), 150, ''),
                'path' => $path,
                'sha256' => $sha,
                'width' => $image->width,
                'height' => $image->height,
                'mime' => 'image/webp',
                'assignable' => true,
            ]);
        } catch (Throwable $failure) {
            $disk->delete($path);
            if ($failure instanceof UniqueConstraintViolationException && AvatarAsset::query()->where('sha256', $sha)->exists()) {
                throw ApiProblem::translated(409, 'avatar_media.duplicate');
            }

            throw $failure;
        }
    }
}
