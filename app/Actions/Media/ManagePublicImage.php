<?php

namespace App\Actions\Media;

use App\Models\Geography\City;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ManagePublicImage
{
    public function upload(UploadedFile $file, array $alt): MediaAsset
    {
        abort_unless(function_exists('imagewebp'), 503, __('errors.document_store_failed'));
        $metadata = @getimagesize($file->path());
        abort_unless($metadata !== false && $metadata[0] * $metadata[1] <= 12_000_000, 422,
            __('validation.dimensions', ['attribute' => __('avatar_media.image')]));
        $source = @file_get_contents($file->path());
        $image = is_string($source) ? @imagecreatefromstring($source) : false;
        abort_unless($image !== false, 422, __('validation.image', ['attribute' => __('avatar_media.image')]));
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        ob_start();
        try {
            if (! imagewebp($image, null, 86)) {
                throw new RuntimeException(__('errors.document_store_failed'));
            }
            $bytes = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $checksum = hash('sha256', $bytes);
        $disk = Storage::disk('local');
        $existing = MediaAsset::query()->where('sha256', $checksum)->first();
        if ($existing !== null) {
            if ($existing->source === 'administrator' && ! $disk->exists($existing->path)) {
                abort_unless($disk->put($existing->path, $bytes), 503, __('errors.document_store_failed'));
            }

            return $existing;
        }

        $path = 'library-images/'.Str::uuid().'.webp';
        abort_unless($disk->put($path, $bytes), 503, __('errors.document_store_failed'));
        try {
            $asset = MediaAsset::query()->firstOrCreate(['sha256' => $checksum], [
                'code' => 'uploaded-'.$checksum, 'path' => $path,
                'name' => Str::limit(mb_scrub($file->getClientOriginalName()), 150, ''),
                'mime' => 'image/webp', 'size_bytes' => strlen($bytes), 'width' => imagesx($image), 'height' => imagesy($image),
                'source' => 'administrator', 'license' => 'operator-upload', 'alt_text' => array_filter($alt), 'synthetic' => false,
            ]);
        } catch (Throwable $failure) {
            $disk->delete($path);
            throw $failure;
        }

        if (! $asset->wasRecentlyCreated) {
            $disk->delete($path);
        }

        return $asset;
    }

    public function assign(MediaAsset $asset, string $kind, int $id): MediaAsset
    {
        return DB::transaction(function () use ($asset, $kind, $id): MediaAsset {
            $current = MediaAsset::query()->lockForUpdate()->findOrFail($asset->id);
            $target = match ($kind) {
                'category' => Category::query()->lockForUpdate()->findOrFail($id),
                'city' => City::query()->lockForUpdate()->findOrFail($id),
                'job' => JobListing::query()->lockForUpdate()->findOrFail($id),
            };
            $target->coverImage()->updateOrCreate(['slot' => MediaAttachment::COVER], ['media_asset_id' => $current->id]);

            return $current->loadCount('attachments');
        }, attempts: 3);
    }

    public function updateMetadata(MediaAsset $asset, string $name, string $locale, ?string $description): MediaAsset
    {
        return DB::transaction(function () use ($asset, $name, $locale, $description): MediaAsset {
            $current = MediaAsset::query()->lockForUpdate()->findOrFail($asset->id);
            $attributes = $current->alt_text ?? [];
            if ($description === null) {
                unset($attributes[$locale]);
            } else {
                $attributes[$locale] = $description;
            }
            $current->update(['name' => $name, 'alt_text' => $attributes]);

            return $current->loadCount('attachments');
        }, attempts: 3);
    }

    public function remove(MediaAsset $asset): void
    {
        DB::transaction(function () use ($asset): void {
            $current = MediaAsset::query()->lockForUpdate()->findOrFail($asset->id);
            abort_if($current->source !== 'administrator' || $current->attachments()->exists(), 409);
            $current->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($current->path));
        }, attempts: 3);
    }
}
