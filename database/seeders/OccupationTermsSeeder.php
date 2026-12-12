<?php

namespace Database\Seeders;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

final class OccupationTermsSeeder extends Seeder
{
    /** Complete the index for installed catalogues predating locale-aware sorting. */
    public function run(OccupationIndex $index): void
    {
        ReferenceEntry::query()->whereIn('kind', OccupationIndex::INDEXED)->whereNotNull('labels')
            ->whereDoesntHave('occupationTerms')->select(['id', 'labels'])
            ->chunkById(100, static function (Collection $entries) use ($index): void {
                $values = [];
                foreach ($entries as $entry) {
                    $values[$entry->id] = array_filter(json_decode($entry->labels, true, flags: JSON_THROW_ON_ERROR), filled(...));
                }
                $index->update($values);
            });
    }
}
