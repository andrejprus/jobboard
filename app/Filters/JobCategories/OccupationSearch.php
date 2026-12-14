<?php

namespace App\Filters\JobCategories;

use App\Filters\BooleanSearch;
use App\Models\JobCategories\OccupationMerge;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class OccupationSearch
{
    /** @param Builder<ReferenceEntry> $entries */
    public static function apply(Builder $entries, string $text): void
    {
        $text = Str::squish($text);
        if (preg_match('/\A[0-9](?:\s*[0-9]){3,5}\z/', $text)) {
            $text = str_replace(' ', '', $text);
        }
        $normalized = OccupationIndex::normalize($text);
        $entries->where(static function (Builder $matches) use ($text, $normalized): void {
            BooleanSearch::whereContainsAny($matches, ['code', 'name', 'search_terms'], [$text]);
            if ($normalized !== $text) {
                BooleanSearch::whereContains($matches, 'search_terms', $normalized, 'or');
            }
            $matches->orWhereIn($matches->getModel()->getQualifiedKeyName(), OccupationMerge::query()
                ->whereIn('duplicate_id', ReferenceEntry::query()->where('code', $text)->select('id'))
                ->select('canonical_id'));
            $matches->orWhereHas('synonyms', static function (Builder $aliases) use ($text, $normalized): void {
                $aliases->visible()->where(static function (Builder $terms) use ($text, $normalized): void {
                    BooleanSearch::whereContains($terms, 'normalized', $normalized);
                    BooleanSearch::whereContains($terms, 'name', $text, 'or');
                });
            })->orWhereHas('sourceRecords', static function (Builder $sources) use ($text, $normalized): void {
                $sources->where(static function (Builder $identifiers) use ($text): void {
                    BooleanSearch::whereContains($identifiers, 'classification_code', $text);
                    if (Str::isUuid($text)) {
                        $identifiers->orWhere('uri', 'http://data.europa.eu/esco/occupation/'.$text);
                    } elseif (str_starts_with($text, 'http')) {
                        $identifiers->orWhere('uri', $text);
                    }
                })->orWhere(static function (Builder $legacy) use ($text, $normalized): void {
                    $legacy->where(static fn (Builder $source) => $source->where('source', LpkDataset::SOURCE)
                        ->orWhereNotExists(OccupationSynonym::query()->whereColumn('reference_id', $legacy->qualifyColumn('reference_id'))->select('reference_id')));
                    BooleanSearch::whereContainsAny($legacy, ['search_terms'], array_unique([$text, $normalized]));
                });
            });
        });
    }

    /** @return Builder<ReferenceEntry> */
    public static function matching(string $kind, string $text, bool $includeInactive = false): Builder
    {
        $query = ReferenceEntry::query()->where('kind', $kind)->unless($includeInactive, static fn (Builder $q) => $q->where('active', true)->withoutInactiveAncestors());
        self::apply($query, $text);

        return $query;
    }
}
