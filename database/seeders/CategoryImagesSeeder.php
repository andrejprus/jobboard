<?php

namespace Database\Seeders;

use App\Models\JobCategories\Category;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Support\Media\StudioMedia;
use Illuminate\Database\Seeder;

final class CategoryImagesSeeder extends Seeder
{
    public function run(): void
    {
        $scenes = [];
        foreach (StudioMedia::entries() as $code => $entry) {
            foreach ($entry['category_codes'] ?? [] as $category) {
                $scenes[$category] = 'studio-'.$code;
            }
        }
        $assets = MediaAsset::query()->whereIn('code', array_values($scenes))->pluck('id', 'code');
        $categories = Category::query()->whereIn('slug', array_keys($scenes))->whereDoesntHave('coverImage')
            ->get(['id', 'slug']);
        $rows = [];
        foreach ($categories as $category) {
            if ($id = $assets->get($scenes[$category->slug])) {
                $rows[] = $category->coverImage()->make([
                    'slot' => MediaAttachment::COVER, 'media_asset_id' => $id,
                ])->getAttributes();
            }
        }
        foreach (array_chunk($rows, 100) as $batch) {
            MediaAttachment::query()->fillAndInsertOrIgnore($batch);
        }
    }
}
