<?php

namespace Database\Seeders;

use App\Models\Geography\City;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Support\Media\StudioMedia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class SystemImagesSeeder extends Seeder
{
    public function run(): void
    {
        if (StudioMedia::check() !== []) {
            throw new RuntimeException('The studio media dataset did not pass validation.');
        }

        $disk = Storage::disk('local');
        $rows = [];
        foreach (StudioMedia::entries() as $code => $entry) {
            $path = 'studio-media/'.$entry['sha256'].'.webp';
            if (! $disk->exists($path) || $disk->checksum($path, ['checksum_algo' => 'sha256']) !== $entry['sha256']) {
                // Only repair the exact content-addressed path in the bundled collection.
                $temporary = 'studio-media/'.Str::uuid().'.part';
                try {
                    if (! $disk->put($temporary, file_get_contents(database_path('data/media/studio/'.$entry['local_path'])))
                        || $disk->checksum($temporary, ['checksum_algo' => 'sha256']) !== $entry['sha256']
                        || ! $disk->move($temporary, $path)) {
                        throw new RuntimeException('Unable to write the studio media file.');
                    }
                } finally {
                    if ($disk->exists($temporary)) {
                        $disk->delete($temporary);
                    }
                }
            }

            $key = 'studio-'.$code;
            $rows[$key] = [
                'code' => $key, 'path' => $path, 'name' => $entry['original_filename'], 'mime' => $entry['mime'],
                'size_bytes' => $entry['bytes'], 'width' => $entry['width'], 'height' => $entry['height'],
                'sha256' => $entry['sha256'], 'source' => $entry['source'], 'license' => $entry['license'],
                'attribution' => $entry['attribution'] ?? null, 'license_url' => $entry['license_url'] ?? null,
                'source_url' => $entry['source_url'] ?? null, 'alt_text' => $entry['alt_text'],
                'synthetic' => $entry['generation_status'] === 'generated',
            ];
        }

        DB::transaction(function () use ($rows): void {
            $stored = MediaAsset::query()->whereIn('code', array_keys($rows))->lockForUpdate()->get()->keyBy('code');
            $updates = $new = [];
            foreach ($rows as $key => $row) {
                $asset = $stored->get($key);
                if ($asset === null) {
                    $new[] = $row;

                    continue;
                }
                if ($asset->sha256 !== $row['sha256'] || $asset->path !== $row['path']) {
                    throw new RuntimeException("Unexpected file bound to studio asset {$key}.");
                }
                $labels = ($asset->alt_text ?? []) + array_diff_key($row['alt_text'], array_flip($asset->excluded_alt_locales ?? []));
                if ($asset->alt_text !== $labels) {
                    $asset->alt_text = $labels;
                    $updates[] = $asset->getAttributes();
                }
            }
            foreach (array_chunk($new, 45) as $batch) {
                MediaAsset::query()->fillAndInsert($batch);
            }
            foreach (array_chunk($updates, 45) as $batch) {
                MediaAsset::query()->upsert($batch, ['code'], ['alt_text']);
            }
            $this->call(CategoryImagesSeeder::class);
            $vilnius = City::query()->where('name', 'Vilnius')->whereRelation('region', 'code', 'LT-VL')->first();
            if ($vilnius !== null) {
                $vilnius->coverImage()->firstOrCreate(['slot' => MediaAttachment::COVER], [
                    'media_asset_id' => MediaAsset::query()->where('code', 'studio-vilnius')->value('id'),
                ]);
            }
        }, attempts: 3);
    }
}
