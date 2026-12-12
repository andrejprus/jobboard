<?php

namespace App\Services\JobCategories;

use App\Support\Settings\EscoDataset;
use Illuminate\Support\Str;
use RuntimeException;

final class OccupationRelease
{
    /** Include editor-approved additions in the identity of a local installation. */
    public static function editorialChecksum(): string
    {
        $digest = hash_init('sha256');
        foreach ([
            'occupations/translations/manifest.json',
            'occupations/translations/branches/manifest.json',
            'occupations/jobboard-specializations.json',
            'occupations/jobboard-branch-links.json',
            'occupations/jobboard-branches.txt',
            'occupations/jobboard-branch-labels.txt',
            'occupations/jobboard-root-labels.txt',
            'occupations/isco-branches.php',
            'occupations/lpk-esco.csv',
            'occupations/lpk-skill-profiles.json',
            'company-management/nace-translations.json',
        ] as $file) {
            hash_update($digest, $file.hash_file('sha256', database_path('data/'.$file)));
        }

        return hash_final($digest);
    }

    /** @return array{version:string,checksum:string,editorial:array{checksum:string,labels:int,descriptions:int,corrections:int},records:array<string,int>,concepts:array<string,int>,links:array<string,int>,languages:array<string,array<string,int>>,untyped_occupation_skills:array<string,string>} */
    public function inspect(EscoDataset $dataset): array
    {
        $translations = EditorialOccupationLabels::open($dataset);
        $editorial = ['checksum' => self::editorialChecksum(), 'labels' => 0, 'descriptions' => 0, 'corrections' => 0];
        $trees = $concepts = $languages = $links = $targets = $codes = $untypedSkills = [];
        foreach (['isco', 'nace', 'occupations', 'skills'] as $name) {
            $known = [];
            $parents = [];
            foreach ($dataset->records($name) as $row) {
                foreach ($translations->take($name, $row) as $field => $localized) {
                    $editorial[$field] += count($localized);
                    $editorial['corrections'] += count(array_intersect_key($localized, $row[$field] ?? []));
                }
                $uri = $row['uri'];
                $code = $row['code'] ?? '';
                // ESCO omits hasSkillType for some digital competencies. Its own
                // essential and optional references still identify them as skills.
                if ($name === 'skills' && isset($targets['skills'][$uri]) && ! self::isTypedSkill($row)
                    && str_starts_with($uri, 'http://data.europa.eu/esco/skill/')) {
                    $untypedSkills[$uri] = $row['labels']['en'];
                }
                $kind = match ($name) {
                    'skills' => self::isTypedSkill($row) || isset($untypedSkills[$uri]) ? 'skills' : 'skill_groups',
                    'occupations' => 'professions',
                    default => $name,
                };
                $concepts[$kind] = ($concepts[$kind] ?? 0) + 1;
                $matches = match ($name) {
                    'isco' => preg_match('/^\d{1,4}$/D', $code) && $uri === 'http://data.europa.eu/esco/isco/C'.$code,
                    'nace' => preg_match('/^(?:[A-Z]|\d{2}(?:\.\d{1,2})?)$/D', $code)
                        && $uri === 'http://data.europa.eu/ux2/nace2.1/'.str_replace('.', '', $code),
                    'occupations' => Str::isUuid(Str::afterLast($uri, '/'))
                        && preg_match('/^\d{4}(?:\.\d+)*$/D', $code) && isset($codes['isco'][substr($code, 0, 4)]),
                    'skills' => str_starts_with($uri, 'http://data.europa.eu/esco/skill/')
                        || str_starts_with($uri, 'http://data.europa.eu/esco/isced-f/'),
                };
                if (! $matches || ($code !== '' && isset($codes[$name][$code]))) {
                    throw new RuntimeException("Invalid {$name} identity {$uri}.");
                }
                if ($code !== '') {
                    $codes[$name][$code] = true;
                }
                foreach ($row['labels'] as $locale => $value) {
                    if (! is_string($value) || blank($value)) {
                        throw new RuntimeException("Invalid {$name} label {$locale} at {$uri}.");
                    }
                    $languages[$kind][$locale] = ($languages[$kind][$locale] ?? 0) + 1;
                }
                $known[$uri] = $kind;
                $parents[$uri] = $row['parents'] ?? [];
                if ($name === 'isco' && $parents[$uri] !== (strlen($code) === 1 ? [] : ['http://data.europa.eu/esco/isco/C'.substr($code, 0, -1)])) {
                    throw new RuntimeException("Invalid ISCO-08 hierarchy at {$uri}.");
                }
                if ($name !== 'occupations') {
                    continue;
                }
                foreach (['essential', 'optional', 'nace', 'related'] as $relation) {
                    $expected = match ($relation) {
                        'nace' => 'nace', 'related' => 'occupations', default => 'skills',
                    };
                    foreach ($row[$relation] ?? [] as $target) {
                        $targets[$expected][$target] = true;
                        $links[$relation] = ($links[$relation] ?? 0) + 1;
                    }
                }
                foreach ($row['synonyms'] ?? [] as $aliases) {
                    $links['alternative_titles'] = ($links['alternative_titles'] ?? 0) + count($aliases);
                }
            }

            $trees[$name] = $known;
            $this->checkParents($parents);
            $links[$name.'_parents'] = array_sum(array_map(count(...), $parents));
        }
        $translations->assertComplete();
        foreach ($targets as $name => $references) {
            $known = $name === 'skills' ? array_filter($trees[$name], static fn (string $kind): bool => $kind === 'skills') : $trees[$name];
            if (array_diff_key($references, $known)) {
                throw new RuntimeException("Unknown {$name} relation in ESCO.");
            }
        }

        return [
            'version' => $dataset->version(), 'checksum' => $dataset->checksum(), 'records' => $dataset->totals(),
            'concepts' => $concepts, 'editorial' => $editorial, 'links' => $links, 'languages' => $languages,
            'untyped_occupation_skills' => $untypedSkills,
        ];
    }

    /** @param array<string,mixed> $record */
    public static function isTypedSkill(array $record): bool
    {
        return str_starts_with($record['uri'], 'http://data.europa.eu/esco/skill/') && ! empty($record['types']);
    }

    /** @param array<string,list<string>> $parents */
    private function checkParents(array $parents): void
    {
        $finished = [];
        $visit = static function (string $uri, array $ancestors) use (&$visit, &$finished, $parents): void {
            if (isset($finished[$uri])) {
                return;
            }
            if (! isset($parents[$uri]) || isset($ancestors[$uri])) {
                throw new RuntimeException("Missing or cyclic parent at {$uri}.");
            }
            $ancestors[$uri] = true;
            foreach ($parents[$uri] as $parent) {
                $visit($parent, $ancestors);
            }
            $finished[$uri] = true;
        };
        foreach (array_keys($parents) as $uri) {
            $visit($uri, []);
        }
        unset($visit);
    }
}
