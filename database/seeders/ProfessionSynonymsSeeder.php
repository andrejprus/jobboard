<?php

namespace Database\Seeders;

use App\Enums\JobCategories\OccupationAliasKind;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class ProfessionSynonymsSeeder extends Seeder
{
    public function run(?string $locale = null, bool $requireAllTargets = false): void
    {
        $this->editorialAliases($locale, $requireAllTargets);
        ReferenceSourceRecord::query()->whereIn('source', ['esco', 'moderated_suggestion'])
            ->whereRelation('reference', 'kind', ReferenceKind::Professions)->select(['id', 'reference_id', 'source', 'metadata'])
            ->chunkById(60, static function (Collection $sources) use ($locale): void {
                $known = OccupationSynonym::query()->whereIn('reference_id', $sources->pluck('reference_id'))
                    ->get(['reference_id', 'locale', 'name'])->mapWithKeys(static fn (OccupationSynonym $alias): array => [
                        $alias->reference_id."\0".$alias->locale."\0".$alias->name => true,
                    ])->all();
                $rows = [];
                foreach ($sources as $source) {
                    foreach ($source->metadata['synonyms'] ?? [] as $language => $aliases) {
                        if ($locale !== null && $locale !== $language) {
                            continue;
                        }
                        foreach ($aliases as $alias) {
                            $name = Str::squish($alias);
                            $key = $source->reference_id."\0".$language."\0".$name;
                            if ($name === '' || isset($known[$key])) {
                                continue;
                            }
                            $known[$key] = true;
                            // The ESCO altLabel property does not imply exact equivalence.
                            $rows[] = [
                                'reference_id' => $source->reference_id, 'locale' => $language, 'name' => $name,
                                'normalized' => OccupationIndex::normalize($name),
                                'kind' => OccupationAliasKind::Alternative->value, 'source' => $source->source,
                            ];
                        }
                    }
                }
                foreach (array_chunk($rows, 140) as $batch) {
                    OccupationSynonym::query()->insertOrIgnore($batch);
                }
            });
    }

    private function editorialAliases(?string $locale, bool $requireAllTargets): void
    {
        $catalog = json_decode(file_get_contents(database_path('data/occupations/jobboard-specializations.json')), true, flags: JSON_THROW_ON_ERROR);
        $rows = [];
        foreach ($catalog['aliases'] as $kind => $aliases) {
            $entries = ReferenceEntry::query()->where('kind', $kind)->whereIn('code', array_keys($aliases))
                ->get(['id', 'code', 'labels'])->keyBy('code');
            foreach ($aliases as $code => $languages) {
                if (! $requireAllTargets && ! $entries->has($code)) {
                    // A standalone sync may run against a partial registry.
                    continue;
                }
                $entry = $entries->get($code) ?? throw new \RuntimeException("Unknown alias target {$code}.");
                $preferred = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                foreach ($languages as $language => $names) {
                    if ($locale !== null && $language !== $locale) {
                        continue;
                    }
                    foreach ($names as $name) {
                        if ($name === ($preferred[$language] ?? null)) {
                            continue;
                        }
                        $rows[] = [
                            'reference_id' => $entry->id, 'locale' => $language, 'name' => $name,
                            'normalized' => OccupationIndex::normalize($name),
                            'kind' => (preg_match('/^[A-Z]{2,6}$/D', $name) ? OccupationAliasKind::Abbreviation : OccupationAliasKind::Local)->value,
                            'source' => 'jobboard',
                        ];
                    }
                }
            }
        }
        foreach (array_chunk($rows, 140) as $batch) {
            OccupationSynonym::query()->insertOrIgnore($batch);
        }
    }
}
