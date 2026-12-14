<?php

namespace App\Services\JobCategories;

use App\Support\Settings\EscoDataset;
use Illuminate\Support\Arr;

final class OccupationAliases
{
    /**
     * Match only a unique title in the same four-digit ISCO group.
     * This expands search vocabulary without migrating any user references.
     */
    public function forDataset(LpkDataset $dataset): array
    {
        $matches = [];
        foreach ($dataset->rows['professions'] as $row) {
            $matches[$row['parent']][mb_strtolower($row['labels']['lt'])][] = $row['code'];
        }
        $vocabulary = $ambiguous = [];
        $esco = EscoDataset::open(database_path('data/occupations'));
        foreach ($esco->records('occupations') as $record) {
            $group = substr($record['code'] ?? '', 0, 4);
            $codes = $matches[$group][mb_strtolower($record['labels']['lt'] ?? '')] ?? [];
            if (count($codes) !== 1) {
                continue;
            }
            [$code] = $codes;
            if (isset($vocabulary[$code])) {
                $ambiguous[$code] = true;
            }
            $vocabulary[$code] = [
                'esco' => $record['uri'],
                'terms' => array_values(array_unique(Arr::flatten([$record['labels'], $record['synonyms'] ?? []]))),
            ];
        }
        $vocabulary = array_diff_key($vocabulary, $ambiguous);
        $extra = json_decode(file_get_contents(database_path('data/occupations/lpk/aliases.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($extra as $code => $terms) {
            if (! isset($dataset->rows['professions'][$code]) || ! is_array($terms) || ! array_is_list($terms)
                || array_filter($terms, static fn ($term) => ! is_string($term) || trim($term) === '')) {
                throw new \RuntimeException("LPK: aliases.$code");
            }
            $vocabulary[$code]['terms'] = [...($vocabulary[$code]['terms'] ?? []), ...$terms];
        }

        return $vocabulary;
    }
}
