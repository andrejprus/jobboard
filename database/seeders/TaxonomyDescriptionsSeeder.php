<?php

namespace Database\Seeders;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\EditorialTaxonomyNotes;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class TaxonomyDescriptionsSeeder extends Seeder
{
    public function run(?string $locale = null): void
    {
        $this->synchronize(EditorialTaxonomyNotes::open(), $locale);
    }

    /** Standalone installations can omit some parts of the occupational catalog. */
    public function synchronize(EditorialTaxonomyNotes $package, ?string $locale = null): void
    {
        DB::transaction(function () use ($package, $locale) {
            $updated = false;
            foreach ($package->records($locale)->chunk(150) as $block) {
                foreach ($block->collect()->groupBy('kind') as $kind => $group) {
                    $notes = $group->pluck('translations', 'code')->all();
                    $changes = [];
                    foreach (ReferenceEntry::query()->where('kind', $kind)->whereIn('code', array_keys($notes))->get() as $entry) {
                        $localized = json_decode($entry->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                        $sources = $entry->description_revisions ?? [];
                        $changed = false;
                        foreach ($notes[$entry->code] as $language => $text) {
                            $previous = $localized[$language] ?? null;
                            $source = $sources[$language] ?? null;
                            if ($source === 'editor') {
                                continue;
                            }
                            if (filled($previous) && $previous !== $text && $source !== hash('xxh3', $previous)) {
                                $sources[$language] = 'editor';
                                $changed = true;

                                continue;
                            }
                            $fingerprint = hash('xxh3', $text);
                            if ($source !== $fingerprint || $previous !== $text) {
                                $sources[$language] = $fingerprint;
                                $localized[$language] = $text;
                                $changed = true;
                            }
                        }
                        if ($changed) {
                            $entry->description_revisions = $sources;
                            $entry->description_labels = json_encode($localized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            $changes[] = $entry->getAttributes();
                        }
                    }
                    if ($changes) {
                        $updated = true;
                        ReferenceEntry::withoutTimestamps(fn () => ReferenceEntry::query()->upsert($changes, ['id'], ['description_labels', 'description_revisions']));
                    }
                }
            }
            if ($updated) {
                OccupationIndex::invalidate();
            }
        });
    }
}
