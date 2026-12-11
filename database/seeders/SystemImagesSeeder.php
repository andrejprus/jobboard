<?php

namespace Database\Seeders;

use App\Models\Geography\City;
use App\Models\JobCategories\Category;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Support\Media\StudioMedia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class SystemImagesSeeder extends Seeder
{
    private const CATEGORY_SCENES = [
        'engineering' => 'software', 'design' => 'design', 'marketing' => 'retail', 'sales' => 'hospitality',
        'product' => 'science', 'customer-support' => 'onboarding', 'finance' => 'finance', 'hr' => 'education',
    ];

    public function run(): void
    {
        if (StudioMedia::check() !== []) {
            throw new RuntimeException('The studio media dataset did not pass validation.');
        }

        $disk = Storage::disk('local');
        foreach (StudioMedia::entries() as $code => $entry) {
            $path = 'studio-media/'.$entry['sha256'].'.webp';
            if (! $disk->exists($path) && ! $disk->put($path, file_get_contents(StudioMedia::path($code)))) {
                throw new RuntimeException('Unable to write the studio media file.');
            }
            MediaAsset::query()->firstOrCreate(['code' => 'studio-'.$code], [
                'path' => $path, 'name' => $entry['original_filename'], 'mime' => $entry['mime'],
                'size_bytes' => $entry['bytes'], 'width' => $entry['width'], 'height' => $entry['height'],
                'sha256' => $entry['sha256'], 'source' => $entry['source'], 'license' => $entry['license'],
                'attribution' => $entry['attribution'] ?? null, 'license_url' => $entry['license_url'] ?? null,
                'source_url' => $entry['source_url'] ?? null, 'alt_text' => $entry['alt_text'] ?? [],
                'synthetic' => $entry['generation_status'] === 'generated',
            ]);
        }

        $assets = MediaAsset::query()->whereIn('code', array_values(array_map(fn (string $code): string => 'studio-'.$code, self::CATEGORY_SCENES)))->get()->keyBy('code');
        foreach (Category::query()->whereIn('slug', array_keys(self::CATEGORY_SCENES))->lazyById(50) as $category) {
            $category->coverImage()->firstOrCreate(['slot' => MediaAttachment::COVER], [
                'media_asset_id' => $assets['studio-'.self::CATEGORY_SCENES[$category->slug]]->id,
            ]);
        }
        $vilnius = City::query()->where('name', 'Vilnius')->whereRelation('region', 'code', 'LT-VL')->first();
        if ($vilnius !== null) {
            $vilnius->coverImage()->firstOrCreate(['slot' => MediaAttachment::COVER], [
                'media_asset_id' => MediaAsset::query()->where('code', 'studio-vilnius')->value('id'),
            ]);
        }

    }
}
