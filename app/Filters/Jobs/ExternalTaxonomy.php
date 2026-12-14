<?php

namespace App\Filters\Jobs;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\JobCategories\ReferenceKind;
use App\Filters\BooleanSearch;
use App\Filters\JsonFlag;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Queries\Jobs\ExternalVacancyConditions;
use App\Rules\Jobs\JobTaxonomyFilters;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Builder;

final class ExternalTaxonomy
{
    /**
     * @template T of PartnerVacancy|UztVacancy
     *
     * @param  Builder<T>  $query
     */
    public static function apply(Builder $query, array $filters): void
    {
        $categories = JobTaxonomyFilters::ids($filters, 'category_id');
        $branches = JobTaxonomyFilters::ids($filters, 'subcategory_id');
        $roles = JobTaxonomyFilters::ids($filters, 'profession_id');
        if (! $categories && ! $branches && ! $roles) {
            return;
        }

        $professions = self::active(ReferenceKind::Professions);
        if ($roles) {
            $professions->whereKey($roles);
        }
        if (! $categories && ! $branches) {
            $query->whereIn('profession_id', $professions);

            return;
        }

        // Retain full roots alongside individually selected branches of other roots.
        $whole = $branches ? JobSearchFilters::wholeCategories($categories, $branches) : $categories;
        // Counts embed this query in other Eloquent subqueries. Flatten only
        // the selected reference paths here, never the matching vacancies.
        $roots = ReferenceEntry::query()->where('kind', ReferenceKind::Categories)
            ->where('active', true)->whereIn('native_id', $whole)->pluck('native_id', 'id')->all();
        $selected = self::active(ReferenceKind::Subcategories)
            ->where(static fn (Builder $choices) => $choices->whereKey($branches)->orWhereIn('parent_id', array_keys($roots)))
            ->pluck('id')->all();
        $paths = [...array_keys($roots), ...$selected];
        $linked = OccupationReferenceLink::query()->enabled()->where('kind', OccupationLinkKind::Category)
            ->whereIn('reference_id', $paths)->select('occupation_id');
        $professions->where(static fn (Builder $matches) => $matches
            ->whereIn('parent_id', $paths)->orWhereIn('id', $linked));

        $partial = ! $roles && $query->getModel() instanceof PartnerVacancy;
        $query->where(static function (Builder $matches) use ($professions, $partial, $selected, $roots): void {
            $matches->whereIn('profession_id', $professions);
            if ($partial) {
                // A source may establish only a branch or a sector. Never fall back
                // to that broader path for a hidden or non-matching profession.
                $matches->orWhere(static fn (Builder $less) => $less->whereNull('profession_id')
                    ->where(static fn (Builder $parts) => $parts->whereIn('subcategory_id', $selected)
                        ->orWhere(static fn (Builder $sector) => $sector->whereNull('subcategory_id')
                            ->whereIn('category_id', array_values($roots)))));
            }
        });
    }

    /** Unquoted catalogue labels also match as a phrase. Preserve explicit Boolean operators. */
    public static function expression(string $query): string
    {
        return str_contains($query, ' ') && ! preg_match('/"|(?:^|\s)(?:-|(?:OR|NOT|AND)(?:\s|$))/i', $query)
            ? '"'.$query.'" OR '.$query : $query;
    }

    /** @param Builder<PartnerVacancy>|Builder<UztVacancy> $query */
    public static function orWhereProfessionContains(Builder $query, string $term): void
    {
        $roles = self::active(ReferenceKind::Professions);
        $roles->where(static function (Builder $conditions) use ($term): void {
            BooleanSearch::whereContainsAny($conditions, ['search_terms', 'code'], [$term]);
            $conditions->orWhereIn('id', OccupationSynonym::query()->visible()
                ->where('normalized', OccupationIndex::normalize($term))->select('reference_id'));
        });
        $query->orWhere(static fn (Builder $matches) => $matches->whereNotNull('profession_id')->whereIn('profession_id', $roles));
    }

    /**
     * Match whole words in translated conditions and complete catalogue names for large dictionaries.
     * Each predicate is nullable outside a positive group, so NOT also includes rows without that field.
     *
     * @param  Builder<PartnerVacancy>|Builder<UztVacancy>  $query
     */
    public static function orWhereConditionsMatch(Builder $query, string $term, ExternalVacancyConditions $conditions): void
    {
        if (mb_strlen($term) < 2 || ! preg_match('/\p{L}/u', $term)) {
            return;
        }
        foreach ($conditions->forTerm($term) as [$field, $value]) {
            $query->orWhere(static function (Builder $matches) use ($field, $value): void {
                $column = 'facts->'.$field;
                $matches->whereNotNull($column);
                if ($value === true) {
                    JsonFlag::enabled($matches, $column);
                } elseif (in_array($field, ['languages', 'skills', 'certifications', 'benefits'], true)) {
                    $matches->whereJsonContains($column, $value);
                } else {
                    $matches->where($column, $value);
                }
            });
        }
    }

    /** @return Builder<ReferenceEntry> */
    private static function active(ReferenceKind $kind): Builder
    {
        return ReferenceEntry::query()->where('kind', $kind)->where('active', true)
            ->withoutInactiveAncestors()->select('id');
    }
}
