<?php

namespace App\Actions\Media;

use App\Models\Geography\City;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Support\Integrations\WebpImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class ManagePublicImage
{
    public function upload(UploadedFile $file, array $alt): MediaAsset
    {
        $image = WebpImage::fromUpload($file, maxPixels: 12_000_000);
        $bytes = $image->bytes;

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
                'mime' => 'image/webp', 'size_bytes' => strlen($bytes), 'width' => $image->width, 'height' => $image->height,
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

    /** @param 'category'|'city'|'job' $kind */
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
            $removed = array_fill_keys($current->excluded_alt_locales ?? [], true);
            if ($description === null) {
                $removed[$locale] = true;
                unset($attributes[$locale]);
            } else {
                unset($removed[$locale]);
                $attributes[$locale] = $description;
            }
            $current->update(['name' => $name, 'alt_text' => $attributes, 'excluded_alt_locales' => array_keys($removed)]);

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
