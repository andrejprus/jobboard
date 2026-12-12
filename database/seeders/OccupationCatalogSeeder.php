<?php

namespace Database\Seeders;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\OccupationImport;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Skills\Skill;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Settings\EscoDataset;
use App\Support\Settings\ReferenceSearchTerms;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;

final class OccupationCatalogSeeder extends Seeder
{
    private const SOURCES = [
        'isco' => 'isco_groups',
        'skills' => 'skills',
        'occupations' => 'professions',
    ];

    public function run(?string $datasetPath = null, ?string $locale = null): void
    {
        $dataset = EscoDataset::open($datasetPath ?? database_path('data/occupations'));
        $inspection = (new OccupationRelease)->inspect($dataset);
        DB::transaction(function () use ($dataset, $datasetPath, $locale, $inspection): void {
            $this->callWith(CompanyIndustryClassificationSeeder::class, ['datasetPath' => $datasetPath]);
            $this->call(JobCategoryTreeSeeder::class);
            $branches = ReferenceEntry::query()->where('kind', 'subcategories')->pluck('id', 'code')->all();
            $mapping = require database_path('data/occupations/isco-branches.php');
            if (array_diff($mapping, array_keys($branches)) !== []) {
                throw new RuntimeException('An ISCO mapping references a missing JobBoard branch.');
            }
            $fallback = $this->otherOccupations();
            $installedClassifications = ReferenceSourceRecord::query()->where('source', 'isco-08')
                ->pluck('uri')->flip()->all();
            $untypedSkills = $inspection['untyped_occupation_skills'];
            $isSkill = static fn (array $row): bool => OccupationRelease::isTypedSkill($row) || isset($untypedSkills[$row['uri']]);
            $this->restoreUntypedSkills($untypedSkills);

            foreach (self::SOURCES as $source => $kind) {
                foreach (LazyCollection::make(fn () => $dataset->records($source))->chunk(60) as $records) {
                    if ($kind === 'skills') {
                        $this->addReferences($records->reject($isSkill)->values()->all(), 'skill_groups', $source, $dataset->version(), $branches, $mapping, $fallback);
                        $records = $records->filter($isSkill)->values();
                    }
                    $this->addReferences($records->all(), $kind, $source, $dataset->version(), $branches, $mapping, $fallback);
                }
            }

            $references = ReferenceSourceRecord::query()->pluck('reference_id', 'uri')->all();
            $this->linkSourceConcepts($dataset, $references, $installedClassifications);
            $this->linkEditorialBranches($references);
            $this->callWith(ProfessionSpecializationsSeeder::class, ['references' => $references]);
            $this->callWith(LpkOccupationRelationsSeeder::class, ['references' => $references]);
            $this->callWith(OccupationTranslationsSeeder::class, ['datasetPath' => $datasetPath, 'locale' => $locale]);
            $this->callWith(ProfessionSynonymsSeeder::class, ['locale' => $locale, 'requireAllTargets' => true]);
            $this->call(OccupationTermsSeeder::class);
            $import = OccupationImport::query()->firstOrNew([
                'source' => 'esco', 'version' => $dataset->version(), 'locale' => $locale ?? '*', 'checksum' => $dataset->checksum(),
            ]);
            if (! $import->exists || ($import->statistics['editorial']['checksum'] ?? null) !== $inspection['editorial']['checksum']) {
                $import->fill(['statistics' => $inspection, 'imported_at' => now()])->save();
            }
            OccupationIndex::invalidate();
        }, attempts: 3);
    }

    /** @param array<string,string> $officialNames English source labels keyed by URI */
    private function restoreUntypedSkills(array $officialNames): void
    {
        $sources = ReferenceSourceRecord::query()->where('source', 'esco')->whereIn('uri', array_keys($officialNames))
            ->whereRelation('reference', 'kind', 'skill_groups')->with('reference')->get();
        foreach ($sources as $source) {
            $reference = $source->reference ?? throw new RuntimeException('An ESCO skill has no entry.');
            $skill = Skill::query()->firstOrCreate(['name' => $officialNames[$source->uri]]);
            if ($skill->referenceEntry()->exists()) {
                throw new RuntimeException("Duplicate skill identity for {$source->uri}.");
            }
            ReferenceEntry::withoutTimestamps(fn () => $reference->forceFill(['kind' => 'skills', 'native_id' => $skill->id])->save());
        }
    }

    /** @param array<string, int> $references */
    private function linkEditorialBranches(array $references): void
    {
        $catalog = json_decode(file_get_contents(database_path('data/occupations/jobboard-branch-links.json')), true, flags: JSON_THROW_ON_ERROR);
        $translations = file(database_path('data/occupations/jobboard-branch-labels.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($translations === false) {
            throw new RuntimeException('JobBoard branch translations are missing.');
        }
        $editorial = [];
        foreach ($translations as $line) {
            [$code, $lithuanian, $russian] = explode('|', $line, 3);
            $editorial[$code] = ['lt' => $lithuanian, 'ru' => $russian];
        }
        $branches = ReferenceEntry::query()->whereIn('kind', ['categories', 'subcategories'])
            ->get(['id', 'code', 'name', 'labels', 'created_at', 'updated_at'])->keyBy('code');
        $relations = [];
        foreach (array_keys($catalog + $editorial) as $code) {
            $branch = $branches->get($code);
            if ($branch === null) {
                throw new RuntimeException("Unknown editorial branch {$code}.");
            }
            $current = json_decode($branch->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $source = $catalog[$code]['labels'] ?? [];
            $previous = ['en' => $branch->name, ...$source];
            $defaults = ($editorial[$code] ?? []) + $source;
            $labels = ($current === [] || $current === ['en' => $branch->name] || $current == $previous) && $defaults !== [] && $branch->created_at == $branch->updated_at
                ? ['en' => $branch->name, ...$defaults] : $current;
            if ($labels !== $current) {
                ReferenceEntry::withoutTimestamps(fn () => $branch->forceFill(['labels' => $this->json($labels)])->save());
            }
            foreach (array_keys($catalog[$code]['links'] ?? []) as $uri) {
                $occupation = $references['http://data.europa.eu/esco/occupation/'.$uri] ?? null;
                if ($occupation === null) {
                    throw new RuntimeException("Unknown ESCO occupation {$uri} in {$code}.");
                }
                $relations[] = $this->link($occupation, $branch->id, Link::Category);
            }
        }
        foreach (array_chunk($relations, 240) as $chunk) {
            OccupationReferenceLink::query()->insertOrIgnore($chunk);
        }
    }

    private function otherOccupations(): int
    {
        $native = Category::query()->firstOrCreate(['slug' => 'other-occupations'], ['name' => 'Other occupations']);

        return ReferenceEntry::unguarded(fn () => ReferenceEntry::query()->firstOrCreate(['kind' => 'categories', 'code' => 'other-occupations'], [
            'name' => $native->name,
            'native_id' => $native->id,
        ]))->id;
    }

    private function addReferences(array $records, string $kind, string $source, string $version, array $branches, array $mapping, int $fallback): void
    {
        $known = ReferenceSourceRecord::query()->whereIn('uri', array_column($records, 'uri'))->pluck('reference_id', 'uri');
        $records = array_values(array_filter($records, static fn (array $row): bool => ! $known->has($row['uri'])));
        if ($records === []) {
            return;
        }

        $nativeIds = $kind === 'skills' ? $this->nativeSkills($records) : collect();
        $now = now();
        $entries = [];
        $codes = [];
        foreach ($records as $row) {
            $uri = $row['uri'];
            $name = $row['labels']['en'];
            $code = $this->code($source, $uri);
            $id = $nativeIds->get($name);
            $codes[$uri] = $code;
            $entries[] = [
                'kind' => $kind, 'code' => $code, 'name' => $name, 'native_id' => $id,
                'parent_id' => $kind === 'professions' ? $this->branch($row['code'] ?? '', $branches, $mapping) ?? $fallback : null,
                'labels' => $this->json($row['labels']),
                'search_terms' => ReferenceSearchTerms::flatten($row['labels']),
                'description' => $row['descriptions']['en'] ?? null,
                'description_labels' => $this->json($row['descriptions'] ?? []),
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        ReferenceEntry::query()->insertOrIgnore($entries);
        $idsByCode = ReferenceEntry::query()->where('kind', $kind)->whereIn('code', array_values($codes))->pluck('id', 'code');
        $idsByNative = $kind === 'skills'
            ? ReferenceEntry::query()->where('kind', $kind)->whereIn('native_id', $nativeIds->values())->pluck('id', 'native_id') : collect();
        $identities = [];
        foreach ($records as $row) {
            $uri = $row['uri'];
            $reference = $idsByCode->get($codes[$uri]) ?? $idsByNative->get($nativeIds->get($row['labels']['en']));
            if ($reference === null) {
                throw new RuntimeException("Failed to register {$uri}.");
            }
            $identities[] = [
                'reference_id' => $reference, 'source' => match ($source) {
                    'isco' => 'isco-08', default => 'esco'
                },
                'version' => $version, 'uri' => $uri, 'classification_code' => $row['code'] ?? null,
                'metadata' => $this->json(array_intersect_key($row, array_flip(['synonyms', 'parents', 'types', 'regulation', 'related']))),
                'search_terms' => ReferenceSearchTerms::flatten($row['synonyms'] ?? []),
            ];
        }
        ReferenceSourceRecord::query()->insertOrIgnore($identities);
    }

    private function nativeSkills(array $records): Collection
    {
        $names = array_unique(array_map(static fn (array $record): string => $record['labels']['en'], $records));
        $now = now();
        Skill::query()->insertOrIgnore(array_map(static fn (string $name): array => [
            'name' => $name, 'created_at' => $now, 'updated_at' => $now,
        ], $names));

        return Skill::query()->whereIn('name', $names)->pluck('id', 'name');
    }

    private function linkSourceConcepts(EscoDataset $dataset, array $references, array $installedClassifications): void
    {
        $types = [
            'essential' => Link::EssentialSkill, 'optional' => Link::OptionalSkill,
            'parents' => Link::Broader, 'related' => Link::Related, 'nace' => Link::Industry,
        ];
        foreach (LazyCollection::make(fn () => $dataset->records('occupations'))->chunk(35) as $records) {
            $links = [];
            foreach ($records as $row) {
                $profession = $references[$row['uri']];
                $code = substr($row['code'] ?? '', 0, 4);
                $isco = $references['http://data.europa.eu/esco/isco/C'.$code] ?? null;
                if ($isco !== null) {
                    $links[] = $this->link($profession, $isco, Link::Classification);
                }
                foreach ($types as $key => $type) {
                    foreach ($row[$key] ?? [] as $uri) {
                        $target = $references[$uri] ?? null;
                        if ($target !== null && $target !== $profession) {
                            $links[] = $this->link($profession, $target, $type);
                        }
                    }
                }
            }
            foreach (array_chunk($links, 240) as $chunk) {
                OccupationReferenceLink::query()->insertOrIgnore($chunk);
            }
        }
        foreach (LazyCollection::make(fn () => $dataset->records('skills'))->chunk(120) as $records) {
            $links = [];
            foreach ($records as $row) {
                foreach ($row['parents'] ?? [] as $uri) {
                    $parent = $references[$uri] ?? null;
                    if ($parent !== null && $parent !== $references[$row['uri']]) {
                        $links[] = $this->link($references[$row['uri']], $parent, Link::Broader);
                    }
                }
            }
            foreach (array_chunk($links, 240) as $chunk) {
                OccupationReferenceLink::query()->insertOrIgnore($chunk);
            }
        }
        foreach (LazyCollection::make(fn () => $dataset->records('isco'))->chunk(80) as $records) {
            $parents = [];
            foreach ($records as $row) {
                if (isset($installedClassifications[$row['uri']]) || empty($row['parents'])) {
                    continue;
                }
                $parent = $references[$row['parents'][0]] ?? throw new RuntimeException('Missing ISCO-08 parent.');
                $parents[$references[$row['uri']]] = $parent;
            }
            if ($parents !== []) {
                $rows = ReferenceEntry::query()->whereKey(array_keys($parents))->whereNull('parent_id')->get()
                    ->map(static fn (ReferenceEntry $entry): array => [...$entry->getAttributes(), 'parent_id' => $parents[$entry->id]])->all();
                if ($rows !== []) {
                    ReferenceEntry::query()->upsert($rows, ['id'], ['parent_id', 'updated_at']);
                }
            }
        }
    }

    private function branch(string $code, array $branches, array $mapping): ?int
    {
        for ($length = min(strlen($code), 4); $length > 0; $length--) {
            $key = $mapping[substr($code, 0, $length)] ?? null;
            if ($key !== null) {
                return $branches[$key];
            }
        }

        return null;
    }

    private function code(string $source, string $uri): string
    {
        $segment = Str::afterLast($uri, '/');

        return $source.'-'.strtolower($segment);
    }

    private function json(array $data): string
    {
        return json_encode((object) $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function link(int $occupation, int $reference, Link $kind): array
    {
        return ['occupation_id' => $occupation, 'reference_id' => $reference, 'kind' => $kind->value];
    }
}
