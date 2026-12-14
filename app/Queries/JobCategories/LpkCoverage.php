<?php

namespace App\Queries\JobCategories;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class LpkCoverage
{
    /** @param list<string> $locales */
    public function inspect(LpkDataset $dataset, array $locales, bool $installed, bool $export): array
    {
        $report = [
            'source' => LpkDataset::SOURCE, 'counts' => $dataset->counts(),
            'coverage' => array_fill_keys($locales, array_fill_keys(array_keys($dataset->rows), 0)),
            'identical' => $dataset->identical, 'issues' => $dataset->issues,
        ];
        $scripts = array_combine($locales, array_map(LpkDataset::script(...), $locales));
        $seen = [];
        if ($installed) {
            ReferenceEntry::query()->whereHas('sourceRecords', static fn (Builder $sources) => $sources->where('source', LpkDataset::SOURCE))
                ->with(['parent:id,kind,code', 'sourceRecords' => static fn ($sources) => $sources->where('source', LpkDataset::SOURCE)])
                ->select(['id', 'parent_id', 'native_id', 'kind', 'code', 'labels', 'active'])
                ->chunkById(150, static function (Collection $entries) use (&$report, &$seen, $dataset, $scripts, $export): void {
                    foreach ($entries as $entry) {
                        $code = $entry->code;
                        $kind = $entry->kind;
                        $row = $dataset->rows[$kind][$code] ?? null;
                        if (! $row || isset($seen[$kind][$code])) {
                            $report['issues'][] = "db:unexpected:$kind:$code";

                            continue;
                        }
                        $seen[$kind][$code] = true;
                        $source = $entry->sourceRecords->first();
                        if ($entry->sourceRecords->count() !== 1 || $source?->classification_code !== $code ||
                            $row['parent'] !== $entry->parent?->code || ($kind === 'categories' && ! $entry->native_id)) {
                            $report['issues'][] = "db:relation:$kind:$code";
                        }
                        $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                        if ($kind !== 'categories' && ($labels['lt'] ?? null) !== $row['labels']['lt']) {
                            $report['issues'][] = 'lt:original:'.$code;
                        }
                        self::countLabels($labels, $scripts, $kind, $code, $report);
                        if ($export) {
                            $report['records'][$kind][] = ['code' => $code, 'parent' => $row['parent'], 'labels' => $labels, 'active' => (bool) $entry->active];
                        }
                    }
                });
        }

        foreach ($dataset->rows as $kind => $rows) {
            foreach ($rows as $row) {
                if ($installed) {
                    if (! isset($seen[$kind][$row['code']])) {
                        $report['issues'][] = 'db:missing:'.$kind.':'.$row['code'];
                    }

                    continue;
                }
                self::countLabels($row['labels'], $scripts, $kind, $row['code'], $report);
                if ($export) {
                    $report['records'][$kind][] = $row;
                }
            }
        }

        $report['issues'] = array_values(array_unique($report['issues']));

        return $report;
    }

    private static function countLabels(array $labels, array $scripts, string $kind, string $code, array &$report): void
    {
        foreach ($scripts as $locale => $script) {
            if (LpkDataset::validForScript($labels[$locale] ?? null, $script)) {
                $report['coverage'][$locale][$kind]++;
            } else {
                $report['issues'][] = $locale.':missing:'.$code;
            }
        }
    }
}
