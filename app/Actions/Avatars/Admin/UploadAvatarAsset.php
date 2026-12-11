<?php

namespace App\Actions\Avatars\Admin;

use App\Exceptions\ApiProblem;
use App\Models\Avatars\AvatarAsset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class UploadAvatarAsset
{
    public function __invoke(UploadedFile $file): AvatarAsset
    {
        $metadata = getimagesize($file->getPathname());
        $sha = hash_file('sha256', $file->getPathname());
        ApiProblem::unless($metadata !== false && $sha !== false, 422, 'avatar_media.invalid_image');

        $extension = match ($metadata[2]) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => throw ApiProblem::translated(422, 'avatar_media.invalid_image'),
        };
        ApiProblem::when(AvatarAsset::query()->where('sha256', $sha)->exists(), 409, 'avatar_media.duplicate');

        $disk = Storage::disk('local');
        $path = $disk->putFileAs('avatars/uploaded', $file, Str::uuid().'.'.$extension);
        ApiProblem::unless(is_string($path), 503, 'avatar_media.write_failed');

        try {
            return AvatarAsset::query()->create([
                'source' => 'uploaded',
                'key' => $sha,
                'name' => Str::limit(mb_scrub($file->getClientOriginalName(), 'UTF-8'), 150, ''),
                'path' => $path,
                'sha256' => $sha,
                'width' => $metadata[0],
                'height' => $metadata[1],
                'mime' => $metadata['mime'],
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
