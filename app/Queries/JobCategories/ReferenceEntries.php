<?php

namespace App\Queries\JobCategories;

use App\Filters\BooleanSearch;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Localization\ManagedLocale;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Queries\Geography\GeographicReferences;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ReferenceEntries
{
    public function __construct(private ReferenceCatalog $catalog) {}

    public function paginate(
        string $kind, int $pageSize, int $page, bool $includeInactive = false, ?int $parentId = null, ?string $search = null, array $ids = [],
        bool $includeNarrower = false,
    ): LengthAwarePaginator {
        $occupationParent = $includeNarrower && $kind === 'positions' && $parentId !== null
            && ReferenceEntry::query()->whereKey($parentId)->where('kind', 'professions')->where('active', true)
                ->withoutInactiveAncestors()->exists() ? $parentId : null;
        $entries = $this->catalog->entries($kind, $includeInactive, $occupationParent);
        if ($parentId !== null && $occupationParent === null) {
            $this->forParent($entries, $kind, $parentId);
        }
        if ($ids !== []) {
            $entries->whereKey($ids);
        }
        if (filled($search)) {
            $this->search($entries, $kind, (string) $search);
        }

        $pageOfEntries = $entries->paginate($pageSize, page: $page)
            ->through(fn (Model $entry) => ReferenceCatalog::present($entry, $kind, $occupationParent));
        if ($includeInactive && $kind === 'skills') {
            $this->catalog->loadSkillSynonyms($pageOfEntries->getCollection());
        }

        return $pageOfEntries;
    }

    private function forParent(Builder $entries, string $kind, int $parent): void
    {
        match ($kind) {
            'cities', 'regions', 'countries' => GeographicReferences::forParent($entries, $kind, $parent),
            'professions' => $entries->inOccupationBranch($parent),
            'categories', 'skills', 'employment_types' => $entries->whereHas('referenceEntry',
                fn (Builder $reference) => $reference->where('parent_id', $parent)),
            'skill_synonyms' => $entries->where('skill_id', $parent),
            'legal_forms' => $entries->where('country_id', $parent),
            default => $entries->where('parent_id', $parent),
        };
    }

    private function search(Builder $entries, string $kind, string $search): void
    {
        $model = $entries->getModel();
        if (isset(GeographicReferences::KINDS[$kind])) {
            GeographicReferences::matchingReference($entries, $kind, $search);

            return;
        }
        $entries->where(function (Builder $matches) use ($model, $kind, $search): void {
            BooleanSearch::whereContainsAny($matches, [$matches->qualifyColumn('name')], [$search]);
            if ($model instanceof ReferenceEntry) {
                $this->searchRegistry($matches, $search, in_array($kind, ['skills', 'professions', 'positions'], true));
            } elseif ($model instanceof SkillSynonym) {
                $matches->orWhere(fn (Builder $synthetic) => $this->syntheticCode($synthetic, 'synonym-', $search));
            } elseif ($model instanceof Skill || $model instanceof Category || $model instanceof JobType) {
                $matches->orWhereHas('referenceEntry', fn (Builder $reference) => $this->searchRegistry(
                    $reference, $search, $model instanceof Skill, boolean: 'and',
                ))->orWhere(function (Builder $native) use ($model, $search): void {
                    $native->whereDoesntHave('referenceEntry');
                    BooleanSearch::whereContains($native, $model instanceof Skill ? $model->getKeyName() : 'slug', $search);
                });
                if ($model instanceof Skill) {
                    $matches->orWhereIn($model->getQualifiedKeyName(), SkillSynonym::matchingSkills([$search]));
                }
            }
        });
    }

    private function searchRegistry(Builder $query, string $term, bool $sourceTerms, string $boolean = 'or'): void
    {
        $query->where(function (Builder $reference) use ($term, $sourceTerms): void {
            BooleanSearch::whereContainsAny($reference, [$reference->qualifyColumn('code'), $reference->qualifyColumn('search_terms')], [$term]);
            if ($sourceTerms) {
                $reference->orWhereHas('sourceRecords', fn (Builder $sources) => BooleanSearch::whereContainsAny(
                    $sources, [$sources->qualifyColumn('search_terms')], [$term],
                ));
            }
        }, boolean: $boolean);
    }

    private function syntheticCode(Builder $query, string $prefix, string $search): void
    {
        $term = strtolower($search);
        if (str_contains($prefix, $term)) {
            $query->whereNotNull($query->getModel()->getKeyName());

            return;
        }
        $number = preg_replace('/^'.preg_quote($prefix, '/').'/', '', $term);
        if (ctype_digit($number ?? '')) {
            BooleanSearch::whereContains($query, $query->getModel()->getKeyName(), $number);

            return;
        }
        $query->whereKey([]);
    }

    public function defaultLocale(): ?string
    {
        return ManagedLocale::query()->where('is_default', true)->value('code');
    }
}
