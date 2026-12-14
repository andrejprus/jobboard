<?php

namespace Database\Seeders;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Skills\Skill;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use App\Support\Settings\ReferenceSearchTerms;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ProfessionSpecializationsSeeder extends Seeder
{
    /** @param array<string,int>|null $references */
    public function run(OccupationIndex $index, ?array $references = null): void
    {
        $catalog = json_decode(file_get_contents(database_path('data/occupations/jobboard-specializations.json')), true, flags: JSON_THROW_ON_ERROR);
        $references ??= ReferenceSourceRecord::query()->where('source', 'esco')->pluck('reference_id', 'uri')->all();

        DB::transaction(function () use ($catalog, $references, $index): void {
            $branches = ReferenceEntry::query()->where('kind', 'subcategories')->pluck('id', 'code')->all();
            $system = SystemSeedCatalog::references();
            foreach (['industries', 'categories'] as $kind) {
                $defaults = $kind === 'categories' ? ['other-occupations' => $catalog['fallback']] : [];
                foreach ($system[$kind] ?? [] as $code => $row) {
                    $defaults[$code] = ['en' => $row['name']];
                }
                $this->synchronize($kind, $defaults, $index, onlyExisting: true);
            }

            $certificates = $this->synchronize('certifications', $catalog['certifications'], $index);
            $skills = $this->skills($catalog, $index);
            $titles = $parents = $professions = [];
            foreach ($catalog['occupations'] as $code => $row) {
                $professions[$code] = $references['http://data.europa.eu/esco/occupation/'.$row['esco']]
                    ?? throw new RuntimeException("Unresolved occupation in local extension {$code}.");
                if (isset($row['labels'])) {
                    $titles[$code] = $row['labels'];
                    $parents[$code] = $branches[$row['branch']];
                }
            }
            $custom = $this->synchronize('professions', $titles, $index, $parents);
            $titles = $parents = $links = [];
            foreach ($catalog['occupations'] as $code => $row) {
                $source = $professions[$code];
                $id = $custom[$code] ?? $source;
                if ($id !== $source) {
                    $links[] = $this->link($id, $source, Link::Broader);
                }
                foreach ($row['also_in'] ?? [] as $branch) {
                    $links[] = $this->link($id, $branches[$branch], Link::Category);
                }
                foreach ($row['positions'] ?? [] as $title => $labels) {
                    $parents[$title] = $id;
                    $titles[$title] = $labels;
                }
            }
            $positions = $this->synchronize('positions', $titles, $index, $parents);
            foreach ($catalog['occupations'] as $code => $row) {
                $sources = [$code => $custom[$code] ?? $professions[$code]] + array_intersect_key($positions, $row['positions'] ?? []);
                foreach ($sources as $subject => $id) {
                    $recommended = $subject === $code ? $row['skills'] ?? [] : $row['position_skills'][$subject] ?? [];
                    foreach ($recommended as $skill) {
                        $target = $skills[$skill] ?? $references['http://data.europa.eu/esco/skill/'.$skill]
                            ?? throw new RuntimeException("Unknown skill {$skill} in {$subject}.");
                        $links[] = $this->link($id, $target, Link::OptionalSkill);
                    }
                    $credentials = $subject === $code ? $row['certifications'] ?? [] : $row['position_certifications'][$subject] ?? [];
                    foreach ($credentials as $key) {
                        $links[] = $this->link($id, $certificates[$key], Link::Certification);
                    }
                }
            }
            foreach (array_chunk($links, 200) as $batch) {
                OccupationReferenceLink::query()->insertOrIgnore($batch);
            }
            OccupationIndex::invalidate();
        });
    }

    /** @return array<string,int> */
    private function skills(array $catalog, OccupationIndex $index): array
    {
        $defaults = $catalog['local_skills'];
        // Registered product and protocol names have the same spelling in each language.
        foreach ($catalog['technologies'] as $key => $name) {
            $defaults[$key] = array_fill_keys(LpkDataset::locales(), $name);
        }
        $names = array_column($defaults, 'en');
        $now = now();
        Skill::query()->insertOrIgnore(array_map(static fn (string $name): array => [
            'name' => $name, 'created_at' => $now, 'updated_at' => $now,
        ], $names));
        $native = Skill::query()->whereIn('name', $names)->pluck('id', 'name');
        $byCode = [];
        foreach ($defaults as $key => $labels) {
            $byCode[$key] = $native->get($labels['en']) ?? throw new RuntimeException("Missing native skill {$key}.");
        }

        return $this->synchronize('skills', $defaults, $index, native: $byCode);
    }

    /**
     * @param  array<string,array<string,string>>  $defaults
     * @param  array<string,int>  $parents
     * @param  array<string,int>  $native
     * @return array<string,int>
     */
    private function synchronize(string $kind, array $defaults, OccupationIndex $index, array $parents = [], array $native = [], bool $onlyExisting = false): array
    {
        $load = static fn () => ReferenceEntry::query()->where('kind', $kind)
            ->where(static fn (Builder $rows) => $rows->whereIn('code', array_keys($defaults))->orWhereIn('native_id', array_values($native)))->get();
        $entries = $load();
        $byCode = $entries->keyBy('code');
        $byNative = $entries->whereNotNull('native_id')->keyBy('native_id');
        $create = $update = $terms = $ids = $inserted = [];
        $now = now();
        foreach ($defaults as $code => $labels) {
            $entry = isset($native[$code]) ? $byNative->get($native[$code]) : $byCode->get($code);
            if ($entry === null && $onlyExisting) {
                continue;
            }
            $current = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $merged = $current + $labels;
            $values = [
                'labels' => json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'search_terms' => in_array($kind, OccupationIndex::INDEXED, true) ? OccupationIndex::terms($merged) : ReferenceSearchTerms::flatten($merged),
            ];
            if ($entry === null) {
                $create[] = [
                    'kind' => $kind, 'code' => $code, 'parent_id' => $parents[$code] ?? null, 'native_id' => $native[$code] ?? null,
                    'name' => $labels['en'], ...$values, 'created_at' => $now, 'updated_at' => $now,
                ];
                $inserted[$code] = $merged;

                continue;
            }
            $ids[$code] = $entry->id;
            if ($current !== $merged && $entry->name === $labels['en'] && $entry->created_at == $entry->updated_at) {
                $update[] = [...$entry->getAttributes(), ...$values];
                $terms[$entry->id] = $merged;
            }
        }
        if ($create) {
            ReferenceEntry::query()->insertOrIgnore($create);
            foreach ($load()->keyBy('code')->filter(static fn (ReferenceEntry $entry): bool => isset($inserted[$entry->code])) as $code => $entry) {
                if (isset($native[$code]) && $entry->native_id !== $native[$code]) {
                    throw new RuntimeException("Conflicting local skill code {$code}.");
                }
                $ids[$code] = $entry->id;
                $terms[$entry->id] = $inserted[$code];
            }
            if (array_diff_key($inserted, $ids)) {
                throw new RuntimeException("Missing local records for {$kind}.");
            }
        }
        if ($update) {
            ReferenceEntry::withoutTimestamps(fn () => ReferenceEntry::query()->upsert($update, ['id'], ['labels', 'search_terms']));
        }
        if ($terms && in_array($kind, OccupationIndex::INDEXED, true)) {
            $index->update($terms);
        }

        return $ids;
    }

    /** @return array{occupation_id:int,reference_id:int,kind:string} */
    private function link(int $occupation, int $reference, Link $kind): array
    {
        return ['occupation_id' => $occupation, 'reference_id' => $reference, 'kind' => $kind->value];
    }
}
