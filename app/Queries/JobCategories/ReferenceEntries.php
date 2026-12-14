<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Filters\BooleanSearch;
use App\Filters\JobCategories\OccupationSearch;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Localization\ManagedLocale;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Queries\Geography\GeographicReferences;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\OccupationPaths;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final readonly class ReferenceEntries
{
    public function __construct(private ReferenceCatalog $catalog) {}

    public function paginate(
        string $kind, int $pageSize, int $page, bool $includeInactive = false, ?int $parentId = null, ?string $search = null, array $ids = [],
        bool $includeNarrower = false, ?string $locale = null, array $codes = [], bool $catalogOnly = false, bool $includePaths = false,
        array $categoryIds = [], array $subcategoryIds = [], bool $groupNames = false,
    ): LengthAwarePaginator {
        $locale ??= app()->getLocale();
        $search = filled($search) ? Str::squish((string) $search) : null;
        $occupational = in_array($kind, OccupationIndex::KINDS, true);
        $installed = $occupational && ReferenceSourceRecord::query()->where('source', LpkDataset::SOURCE)->exists();
        $selection = [];
        if ($kind === 'professions' && ! $includeInactive && ($categoryIds || $subcategoryIds)) {
            $categoryIds = array_map(intval(...), $categoryIds);
            $subcategoryIds = array_map(intval(...), $subcategoryIds);
            sort($categoryIds);
            sort($subcategoryIds);
            $selection = [$categoryIds, $subcategoryIds];
        }
        $groupNames = $groupNames && $kind === 'professions' && ! $includeInactive && ! $ids && ! $codes && ! $catalogOnly;
        $fetch = fn () => $this->page($kind, $pageSize, $page, $includeInactive, $parentId, $search, $ids, $includeNarrower,
            $locale, $codes, $installed && $catalogOnly, $includePaths, $selection ? new ProfessionSelection(...$selection) : null, $groupNames);
        if (! $installed || $includeInactive) {
            return $fetch();
        }
        $key = 'jobboard:occupations:public:v3:'.OccupationIndex::revision().':'.hash('sha256', json_encode([
            $kind, $pageSize, $page, $parentId, $search, $ids, $includeNarrower, $locale, $codes, $catalogOnly, $includePaths, $groupNames, ...$selection,
        ], JSON_THROW_ON_ERROR));
        $data = Cache::remember($key, 300, static function () use ($fetch): array {
            $matches = $fetch();

            // The database cache disallows restoring objects. Store only scalar fields and arrays.
            return ['items' => array_map(static fn (object $item): array => (array) $item, $matches->items()), 'total' => $matches->total()];
        });

        $items = array_map(static fn (array $item): object => (object) $item, $data['items']);

        return new LengthAwarePaginator($items, $data['total'], $pageSize, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]);
    }

    private function page(string $kind, int $pageSize, int $page, bool $includeInactive, ?int $parentId, ?string $search, array $ids,
        bool $includeNarrower, string $locale, array $codes, bool $catalogOnly, bool $includePaths, ?ProfessionSelection $selection, bool $groupNames): LengthAwarePaginator
    {
        $occupationParent = $includeNarrower && $kind === 'positions' && $parentId !== null
            && ReferenceEntry::query()->whereKey($parentId)->where('kind', 'professions')->where('active', true)
                ->withoutInactiveAncestors()->exists() ? $parentId : null;
        $picker = $groupNames ? $this->catalog->publicProfessions() : null;
        $entries = $picker ?? $this->catalog->entries($kind, $includeInactive, $occupationParent);
        if (($includePaths || $selection) && $kind === 'professions' && ! $includeInactive) {
            $entries->with('secondaryBranches.parent');
        }
        if ($selection !== null) {
            $parents = $selection->parents($parentId);
            $linked = OccupationReferenceLink::query()->enabled()->where('kind', OccupationLinkKind::Category)
                ->whereIn('reference_id', $parents)->select('occupation_id');
            $entries->where(static fn (Builder $matches) => $matches
                ->whereIn('parent_id', $parents)->orWhereIn('id', $linked));
        } elseif ($parentId !== null && $occupationParent === null) {
            $this->forParent($entries, $kind, $parentId);
        }
        if ($ids !== []) {
            $entries->whereKey($ids);
        }
        $groups = [];
        if (in_array($kind, OccupationIndex::KINDS, true)) {
            $branch = $picker ? clone $picker : null;
            $this->occupations($entries, $kind, $search, $locale, $codes, $catalogOnly && ! $ids && ! $codes);
            if ($branch !== null) {
                $groups = ProfessionNameGroups::apply($picker, $branch, $locale, $this->defaultLocale(), $search !== null);
            }
        } else {
            if (filled($search)) {
                $this->search($entries, $kind, (string) $search);
            }
            if (in_array($kind, OccupationIndex::INDEXED, true)) {
                $entries->reorder();
                if ($kind === 'industries') {
                    $entries->orderBy('follows_economic_classification');
                }
                $entries->withMin(['occupationTerms as local_order' => static fn (Builder $terms) => $terms->where('locale', $locale)], 'sort_key')
                    ->orderBy('local_order')->orderBy('name')->orderBy('id');
            }
        }

        $pageOfEntries = $entries->paginate($pageSize, page: $page)
            ->through(function (Model $entry) use ($kind, $occupationParent, $locale, $parentId, $includePaths, $selection, $groups): object {
                $row = ReferenceCatalog::present($entry, $kind, $occupationParent, $locale);
                if (isset($groups[$row->id])) {
                    $row->profession_ids = $groups[$row->id];
                }
                if ($entry instanceof ReferenceEntry && $entry->relationLoaded('secondaryBranches')) {
                    $paths = OccupationPaths::for($entry, $locale, $parentId);
                    if ($selection !== null) {
                        $paths = array_values(array_filter($paths, $selection->contains(...)));
                    }
                    if ($includePaths) {
                        $row->related_category_ids = OccupationPaths::categoryIds($entry);
                        $row->paths = $paths;
                    }
                    if (isset($paths[0])) {
                        foreach (['category_id', 'category_key', 'subcategory_id', 'subcategory_code'] as $field) {
                            $row->{$field} = $paths[0][$field];
                        }
                    }
                }

                return $row;
            });
        if ($includeInactive && $kind === 'skills') {
            $this->catalog->loadSkillSynonyms($pageOfEntries->getCollection());
        }

        if ($includeInactive && in_array($kind, OccupationIndex::INDEXED, true)) {
            $locales = LpkDataset::locales();
            foreach ($pageOfEntries as $entry) {
                $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $entry->missing_locales = array_values(array_filter($locales, static fn (string $code): bool => blank($labels[$code] ?? null)));
            }
        }

        return $pageOfEntries;
    }

    private function occupations(Builder $entries, string $kind, ?string $search, string $locale, array $codes, bool $catalogOnly): void
    {
        $category = $kind === 'categories';
        if ($catalogOnly) {
            if ($category) {
                $entries->whereRelation('referenceEntry.sourceRecords', 'source', LpkDataset::SOURCE);
            } else {
                $entries->whereRelation('sourceRecords', 'source', LpkDataset::SOURCE);
            }
        }
        if ($codes) {
            $entries->whereIn($category ? 'slug' : 'code', $codes);
        }
        $entries->reorder();
        if ($search !== null) {
            if ($category) {
                $entries->where(static function (Builder $categories) use ($search): void {
                    BooleanSearch::whereContainsAny($categories, ['name', 'slug'], [$search]);
                    $categories->orWhereIn($categories->getModel()->getQualifiedKeyName(),
                        OccupationSearch::matching('categories', $search, includeInactive: true)->select('native_id'));
                });
            } else {
                $entries->where(static function (Builder $matches) use ($kind, $search): void {
                    OccupationSearch::apply($matches, $search);
                    if ($kind === 'professions') {
                        $matches->orWhereIn($matches->getModel()->getQualifiedKeyName(),
                            OccupationSearch::matching('positions', $search)->select('parent_id'));
                    }
                });
                $digits = str_replace(' ', '', $search);
                if (preg_match('/\A(?:[0-9]{4}|[0-9]{6})\z/', $digits)) {
                    $entries->withExists(['sourceRecords as exact_lpk' => static fn (Builder $sources) => $sources
                        ->where('source', LpkDataset::SOURCE)->where('classification_code', $digits)])->orderByDesc('exact_lpk');
                }
                if ($kind === 'professions') {
                    $normalized = OccupationIndex::normalize($search);
                    $entries->withExists([
                        'occupationTerms as exact_local_name' => static fn (Builder $terms) => $terms->where('locale', $locale)->where('normalized', $normalized),
                        'occupationTerms as exact_name' => static fn (Builder $terms) => $terms->where('normalized', $normalized),
                        'synonyms as exact_alias' => static fn (Builder $aliases) => $aliases->where('active', true)->where('normalized', $normalized),
                    ])->orderByDesc('exact_local_name')->orderByDesc('exact_name')->orderByDesc('exact_alias');
                }
            }
        }
        $entries->withMin(['occupationTerms as local_order' => static fn (Builder $terms) => $terms->where('locale', $locale)], 'sort_key')
            ->orderBy('local_order')->orderBy($category ? 'slug' : 'code');
    }

    private function forParent(Builder $entries, string $kind, int $parent): void
    {
        match ($kind) {
            'cities', 'regions', 'countries' => GeographicReferences::forParent($entries, $kind, $parent),
            'professions' => $entries->whereIn($entries->getModel()->getQualifiedKeyName(), ReferenceEntry::query()->inOccupationTree($parent)->select('id')),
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
            if ($sourceTerms && $reference->getModel() instanceof ReferenceEntry) {
                OccupationSearch::apply($reference, $term);

                return;
            }
            BooleanSearch::whereContainsAny($reference, [$reference->qualifyColumn('code'), $reference->qualifyColumn('search_terms')],
                array_unique([$term, OccupationIndex::normalize($term)]));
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
