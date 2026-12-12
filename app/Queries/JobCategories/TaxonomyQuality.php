<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Enums\JobCategories\ProfessionSuggestionStatus;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\OccupationImport;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Localization\ManagedLocale;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class TaxonomyQuality
{
    public const KINDS = OccupationIndex::INDEXED;

    public const ISSUES = [
        'without_category', 'without_skills', 'empty_branches', 'missing_labels', 'missing_descriptions', 'duplicate_codes',
        'invalid_parent', 'missing_classification', 'inactive_parent',
    ];

    /** @return list<string> */
    public function locales(): array
    {
        $languages = ManagedLocale::query()->where('active', true)->orderBy('code')->pluck('code')->all();

        return $languages ? array_values($languages) : LpkDataset::locales();
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        $locales = $this->locales();
        $last = OccupationImport::query()->latest('imported_at')->latest('id')->first();
        $counts = [];
        foreach (self::KINDS as $kind) {
            $counts[$kind] = ReferenceEntry::query()->where('kind', $kind)->count();
        }
        $counts['specializations'] = $counts['positions'] + ReferenceEntry::query()
            ->where('kind', ReferenceKind::Professions)
            ->whereHas('outgoingLinks', static fn (Builder $link) => $link->enabled()->where('kind', Link::Broader)
                ->whereRelation('reference', 'kind', ReferenceKind::Professions))->count();
        $counts['synonyms'] = OccupationSynonym::query()->visible()->count();
        $counts['relationships'] = OccupationReferenceLink::query()->enabled()->count();
        $counts['esco_occupations'] = ReferenceSourceRecord::query()->where('source', 'esco')
            ->whereRelation('reference', 'kind', ReferenceKind::Professions)->count();
        $counts['isco_mappings'] = OccupationReferenceLink::query()->enabled()->where('kind', Link::Classification)
            ->whereRelation('occupation', 'kind', ReferenceKind::Professions)
            ->whereRelation('reference', 'kind', 'isco_groups')->count();
        $counts['suggestions'] = ProfessionSuggestion::query()->where('status', ProfessionSuggestionStatus::Pending)->count();

        $labels = $this->labels($locales);
        $problems = [];
        foreach (self::ISSUES as $issue) {
            $problems[$issue] = match ($issue) {
                'missing_labels' => $labels['entries_missing_labels'],
                'missing_descriptions' => $labels['entries_missing_descriptions'],
                default => $this->entries($issue, $locales)->count(),
            };
        }
        unset($labels['entries_missing_labels'], $labels['entries_missing_descriptions']);

        return [
            'counts' => $counts, 'problems' => $problems, 'locales' => $locales, 'translations' => $labels,
            'dataset' => $last ? [
                'version' => $last->version, 'checksum' => $last->checksum, 'imported_at' => $last->imported_at->toISOString(),
            ] : null,
        ];
    }

    /**
     * @param  list<string>  $locales
     * @return Builder<ReferenceEntry>
     */
    public function entries(string $issue, array $locales): Builder
    {
        $entries = ReferenceEntry::query();
        $professions = [ReferenceKind::Subcategories->value, ReferenceKind::Categories->value];
        $branches = static fn (Builder $children) => $children->where('kind', ReferenceKind::Professions)->where('active', true);
        $hasSkills = static fn (Builder $links) => $links->where('enabled', true)->whereIn('kind', [Link::EssentialSkill, Link::OptionalSkill])
            ->whereHas('reference', static fn (Builder $skill) => $skill->where('kind', ReferenceKind::Skills)->where('active', true));

        return match ($issue) {
            'without_category' => $entries->where('kind', ReferenceKind::Professions)
                ->whereDoesntHave('parent', static fn (Builder $q) => $q->whereIn('kind', $professions))
                ->whereDoesntHave('outgoingLinks', static fn (Builder $link) => $link->enabled()->where('kind', Link::Category)
                    ->whereHas('reference', static fn (Builder $branch) => $branch->whereIn('kind', $professions))),
            'without_skills' => $entries->where('kind', ReferenceKind::Professions)
                ->whereDoesntHave('outgoingLinks', $hasSkills),
            'empty_branches' => $entries->where('kind', ReferenceKind::Subcategories)
                ->whereDoesntHave('children', $branches)
                ->whereDoesntHave('incomingLinks', static fn (Builder $links) => $links->enabled()->where('kind', Link::Category)
                    ->whereHas('occupation', $branches)),
            'missing_labels', 'missing_descriptions' => $entries->whereIn('kind', self::KINDS)
                ->where(static function (Builder $labels) use ($locales, $issue): void {
                    $field = $issue === 'missing_labels' ? 'labels' : 'description_labels';
                    $labels->whereNull($field);
                    foreach ($locales as $locale) {
                        $labels->orWhereNull($field.'->'.$locale)->orWhere($field.'->'.$locale, '');
                    }
                }),
            'duplicate_codes' => $entries->whereKey($this->duplicateCodes()),
            'invalid_parent' => $entries->where(static fn (Builder $invalid) => $invalid
                ->where(static fn (Builder $q) => $q->where('kind', ReferenceKind::Categories)->whereNotNull('parent_id'))
                ->orWhere(static fn (Builder $q) => $q->where('kind', ReferenceKind::Subcategories)
                    ->whereDoesntHave('parent', static fn (Builder $p) => $p->where('kind', ReferenceKind::Categories)))
                ->orWhere(static fn (Builder $q) => $q->where('kind', ReferenceKind::Professions)->whereNotNull('parent_id')
                    ->whereDoesntHave('parent', static fn (Builder $p) => $p->whereIn('kind', $professions)))
                ->orWhere(static fn (Builder $q) => $q->where('kind', ReferenceKind::Positions)
                    ->whereDoesntHave('parent', static fn (Builder $p) => $p->where('kind', ReferenceKind::Professions)))),
            'inactive_parent' => $entries->whereIn('kind', self::KINDS)->where('active', true)->whereRelation('parent', 'active', false),
            'missing_classification' => $entries->where('kind', ReferenceKind::Professions)
                ->whereHas('sourceRecords', static fn (Builder $sources) => $sources->whereIn('source', ['esco', LpkDataset::SOURCE]))
                ->whereDoesntHave('outgoingLinks', static fn (Builder $links) => $links->enabled()->where('kind', Link::Classification)
                    ->whereRelation('reference', 'kind', 'isco_groups')),
            default => throw new \InvalidArgumentException('Unknown occupation issue.'),
        };
    }

    /**
     * @param  list<string>  $locales
     * @return array{labels:int,missing:int,entries_missing_labels:int,entries_missing_descriptions:int,descriptions_translated:int,descriptions_missing:int,missing_descriptions_by_locale:array<string,int>,by_locale:array<string,int>,by_kind:array<string,int>}
     */
    public function labels(array $locales): array
    {
        $totals = ['labels' => 0, 'missing' => 0, 'descriptions_translated' => 0, 'descriptions_missing' => 0, 'entries_missing_labels' => 0, 'entries_missing_descriptions' => 0,
            'missing_descriptions_by_locale' => array_fill_keys($locales, 0), 'by_locale' => array_fill_keys($locales, 0), 'by_kind' => array_fill_keys(self::KINDS, 0)];
        ReferenceEntry::query()->whereIn('kind', self::KINDS)->select(['id', 'kind', 'labels', 'description_labels'])
            ->chunkById(400, static function (Collection $entries) use ($locales, &$totals): void {
                foreach ($entries as $entry) {
                    $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                    $descriptions = json_decode($entry->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                    $beforeLabels = $totals['missing'];
                    $beforeDescriptions = $totals['descriptions_missing'];
                    foreach ($locales as $locale) {
                        if (is_string($descriptions[$locale] ?? null) && filled($descriptions[$locale])) {
                            $totals['descriptions_translated']++;
                        } else {
                            $totals['descriptions_missing']++;
                            $totals['missing_descriptions_by_locale'][$locale]++;
                        }
                        if (is_string($labels[$locale] ?? null) && filled($labels[$locale])) {
                            $totals['labels']++;
                        } else {
                            $totals['missing']++;
                            $totals['by_locale'][$locale]++;
                            $totals['by_kind'][$entry->kind]++;
                        }
                    }
                    if ($totals['missing'] > $beforeLabels) {
                        $totals['entries_missing_labels']++;
                    }
                    if ($totals['descriptions_missing'] > $beforeDescriptions) {
                        $totals['entries_missing_descriptions']++;
                    }
                }
            });

        return $totals;
    }

    /** @return list<int> */
    private function duplicateCodes(): array
    {
        // Keep only conflicting IDs. Codes are unique within a kind, not across the whole registry.
        $duplicates = [];
        $previous = null;
        $query = ReferenceEntry::query()->whereIn('kind', self::KINDS)->select(['id', 'kind', 'code'])
            ->orderBy('kind')->orderBy('code')->orderBy('id');
        foreach ($query->cursor() as $entry) {
            if ($previous && $previous->kind === $entry->kind && $previous->code === $entry->code) {
                $duplicates[$entry->id] = $duplicates[$previous->id] = true;
            }
            $previous = $entry;
        }

        return array_keys($duplicates);
    }
}
