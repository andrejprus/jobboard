<?php

namespace App\Queries\Resumes;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Resumes\Resume;
use App\Rules\Resumes\ResumeOccupation;
use App\Services\JobCategories\ReferenceCatalog;

final class ResumeOccupationLabels
{
    /** @param iterable<Resume> $resumes */
    public static function attach(iterable $resumes, ?string $locale = null): void
    {
        $selected = [];
        $codes = [];
        $deepestFirst = array_reverse(ResumeOccupation::KINDS);
        foreach ($resumes as $resume) {
            foreach ($resume->versions as $version) {
                $content = $version->content;
                foreach ($deepestFirst as $field => $kind) {
                    if (isset($content[$field])) {
                        $code = $content[$field];
                        $codes[] = $code;
                        $selected[] = [$version, $kind, $code];
                        break;
                    }
                }
            }
        }

        $labels = self::labels($codes, $locale ?? app()->getLocale());
        foreach ($selected as [$version, $kind, $code]) {
            $version->setAttribute('occupation_label', $labels[$kind][$code] ?? null);
        }
    }

    /** @return list<string> */
    public static function documentLines(array $content, string $locale): array
    {
        $codes = ResumeOccupation::only($content);
        $labels = self::labels(array_values($codes), $locale);
        $lines = [];
        foreach (ResumeOccupation::KINDS as $field => $kind) {
            $code = $codes[$field] ?? null;
            if ($code === null) {
                continue;
            }
            $name = $labels[$kind][$code] ?? null;
            if ($name !== null) {
                $lines[] = $name;
            }
        }

        return $lines;
    }

    /** @param list<string> $codes */
    private static function labels(array $codes, string $locale): array
    {
        $labels = [];
        foreach (array_chunk(array_unique($codes), 400) as $batch) {
            $entries = ReferenceEntry::query()->whereIn('kind', array_values(ResumeOccupation::KINDS))
                ->whereIn('code', $batch)->where('active', true)->withoutInactiveAncestors()
                ->get(['kind', 'code', 'name', 'labels']);
            foreach ($entries as $entry) {
                $name = trim(ReferenceCatalog::label($entry, $locale));
                if ($name !== '' && $name !== $entry->code) {
                    $labels[$entry->kind][$entry->code] = $name;
                }
            }
        }

        return $labels;
    }
}
