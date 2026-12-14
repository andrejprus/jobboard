<?php

namespace Database\Seeders;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SplFileObject;

final class LpkOccupationRelationsSeeder extends Seeder
{
    /** @param array<string,int>|null $references */
    public function run(?array $references = null): void
    {
        $local = ReferenceEntry::query()->where('kind', ReferenceKind::Professions)->fromLpk()->pluck('id', 'code')->all();
        if (! $local) {
            return;
        }
        $references ??= ReferenceSourceRecord::query()->whereIn('source', ['esco', 'isco-08'])->pluck('reference_id', 'uri')->all();
        $profiles = json_decode(file_get_contents(database_path('data/occupations/lpk-skill-profiles.json')), true, flags: JSON_THROW_ON_ERROR);
        $matches = $this->matches($local, $references);
        DB::transaction(function () use ($profiles, $matches, $local, $references): void {
            foreach (array_chunk($local, 60, true) as $occupations) {
                $sources = array_intersect_key($matches, $occupations);
                $aligned = array_column(array_filter($sources, static fn (array $match): bool => $match['aligned']), 'id');
                $defaults = OccupationReferenceLink::query()->enabled()->whereIn('occupation_id', $aligned)
                    ->whereIn('kind', [Link::EssentialSkill, Link::OptionalSkill, Link::Industry, Link::Certification])
                    ->get(['occupation_id', 'reference_id', 'kind'])->groupBy('occupation_id');
                $links = [];
                foreach ($occupations as $code => $id) {
                    $unit = substr((string) $code, 0, 4);
                    $classification = $references['http://data.europa.eu/esco/isco/C'.$unit]
                        ?? throw new RuntimeException("No ISCO group for LPK {$code}.");
                    $links[] = $this->link($id, $classification, Link::Classification);
                    $match = $matches[$code] ?? null;
                    if ($match) {
                        $links[] = $this->link($id, $match['id'], Link::Related);
                        if ($match['aligned']) {
                            foreach ($defaults->get($match['id'], []) as $link) {
                                $links[] = $this->link($id, $link->reference_id, $link->kind);
                            }

                            continue;
                        }
                    }
                    // Neighbouring occupations are never treated as equivalent for skill requirements.
                    $skills = $profiles[$code] ?? $profiles[$unit] ?? $profiles[substr($unit, 0, 3)] ?? [];
                    foreach ($skills as $key) {
                        $target = $references['http://data.europa.eu/esco/skill/'.$key]
                            ?? throw new RuntimeException("Unknown ESCO skill for LPK {$code}.");
                        $links[] = $this->link($id, $target, Link::OptionalSkill);
                    }
                }
                foreach (array_chunk($links, 240) as $rows) {
                    OccupationReferenceLink::query()->insertOrIgnore($rows);
                }
            }
            OccupationIndex::invalidate();
        });
    }

    /**
     * @param  array<string|int,int>  $local
     * @param  array<string,int>  $references
     * @return array<string|int,array{id:int,aligned:bool}>
     */
    private function matches(array $local, array $references): array
    {
        $file = new SplFileObject(database_path('data/occupations/lpk-esco.csv'), 'rb');
        $file->setFlags(SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        $matches = [];
        foreach ($file as $number => $line) {
            $columns = str_getcsv($line, escape: '');
            if ($number === 0 && $columns === ['lpk_code', 'esco_uri', 'relationship']) {
                continue;
            }
            [$code, $uri, $relation] = array_pad($columns, 3, null);
            if (count($columns) !== 3 || ! isset($local[$code], $references[$uri]) || isset($matches[$code])
                || ! str_starts_with($uri, 'http://data.europa.eu/esco/occupation/') || ! in_array($relation, ['aligned', 'related'], true)) {
                throw new RuntimeException('Invalid LPK–ESCO association at row '.($number + 1));
            }
            $matches[$code] = ['id' => $references[$uri], 'aligned' => $relation === 'aligned'];
        }

        return $matches;
    }

    /** @return array{occupation_id:int,reference_id:int,kind:string} */
    private function link(int $occupation, int $reference, Link $kind): array
    {
        return ['occupation_id' => $occupation, 'reference_id' => $reference, 'kind' => $kind->value];
    }
}
