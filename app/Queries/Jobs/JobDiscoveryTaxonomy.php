<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Database\Eloquent\Builder;

final readonly class JobDiscoveryTaxonomy
{
    /** @return list<array{kind: JobDiscoveryKind, entry: Category|ReferenceEntry}> */
    public function hierarchy(JobDiscoveryKind $kind, int $id, bool $registryId = false): array
    {
        if ($kind === JobDiscoveryKind::Categories) {
            $entry = Category::query()->visibleForDiscovery()->with(['referenceEntry', 'coverImage.asset'])
                ->when($registryId, fn (Builder $categories) => $categories->whereRelation('referenceEntry', 'id', $id),
                    fn (Builder $categories) => $categories->whereKey($id))->first() ?? abort(404);

            return [['kind' => $kind, 'entry' => $entry]];
        }

        $entry = $this->entryQuery($kind)->find($id) ?? abort(404);
        $parent = $entry->parent;
        $ancestors = match ($kind) {
            JobDiscoveryKind::Professions => match ($parent?->kind) {
                JobDiscoveryKind::Categories->value => $this->hierarchy(JobDiscoveryKind::Categories, $parent->id, registryId: true),
                JobDiscoveryKind::Subcategories->value => $this->hierarchy(JobDiscoveryKind::Subcategories, $parent->id),
                default => abort(404),
            },
            JobDiscoveryKind::Subcategories => $this->hierarchy(JobDiscoveryKind::Categories, (int) $entry->parent_id, registryId: true),
            default => [],
        };

        return [...$ancestors, ['kind' => $kind, 'entry' => $entry]];
    }

    /** @return Builder<ReferenceEntry> */
    private function entryQuery(JobDiscoveryKind $kind): Builder
    {
        return ReferenceEntry::query()->where('kind', $kind)->where('active', true)
            ->when($kind === JobDiscoveryKind::Professions, static fn (Builder $entries) => $entries->withExists([
                'sourceRecords as standard_profession' => static fn (Builder $source) => $source->whereIn('source', ['esco', LpkDataset::SOURCE]),
                'parent as standard_branch' => static fn (Builder $branch) => $branch->where('kind', JobDiscoveryKind::Subcategories)
                    ->whereRelation('sourceRecords', 'source', LpkDataset::SOURCE),
            ]))
            ->when($kind === JobDiscoveryKind::Subcategories, static fn (Builder $entries) => $entries
                ->withExists(['sourceRecords as lpk' => static fn (Builder $source) => $source->where('source', LpkDataset::SOURCE)]))
            ->withoutInactiveAncestors()->with('parent.parent.parent');
    }

    /** @param Builder<ReferenceEntry> $entries */
    public static function legacyProfession(Builder $entries): void
    {
        $entries->whereDoesntHave('sourceRecords', static fn (Builder $source) => $source->where('source', LpkDataset::SOURCE))
            ->whereDoesntHave('parent', static fn (Builder $branch) => $branch->where('kind', JobDiscoveryKind::Subcategories)->fromLpk());
    }

    /**
     * The language-specific ICU key has to precede pagination. Untranslated
     * legacy branches retain their existing priority and count tiebreakers.
     *
     * @param  Builder<Category>|Builder<ReferenceEntry>  $entries
     */
    public static function localizedOrder(Builder $entries, string $locale): void
    {
        $entries->withMin(['occupationTerms as discovery_label' => static fn (Builder $terms) => $terms->where('locale', $locale)], 'sort_key')
            ->orderBy('discovery_label');
        if ($entries->getModel() instanceof Category) {
            $entries->withAggregate(['referenceEntry as discovery_code' => static fn (Builder $reference) => $reference
                ->whereRelation('sourceRecords', 'source', LpkDataset::SOURCE)], 'code');
        } else {
            $entries->withAggregate(['sourceRecords as discovery_code' => static fn (Builder $sources) => $sources->where('source', LpkDataset::SOURCE)], 'classification_code');
        }
        $entries->orderBy('discovery_code');
    }

    /** @return list<array{kind: JobDiscoveryKind, entry: Category|ReferenceEntry}> */
    public function listingHierarchy(int $categoryId, ?int $subcategoryId): array
    {
        $category = Category::query()->visibleForDiscovery()->with(['referenceEntry', 'coverImage.asset'])->find($categoryId);
        if ($category === null) {
            return [];
        }

        $hierarchy = [['kind' => JobDiscoveryKind::Categories, 'entry' => $category]];
        $parent = $category->referenceEntry;
        if ($subcategoryId !== null && $parent !== null) {
            $subcategory = $this->entryQuery(JobDiscoveryKind::Subcategories)
                ->where('parent_id', $parent->id)->find($subcategoryId);
            if ($subcategory !== null) {
                $hierarchy[] = ['kind' => JobDiscoveryKind::Subcategories, 'entry' => $subcategory];
            }
        }

        return $hierarchy;
    }

    /** @return Builder<Category> */
    public function categories(bool $indexableOnly, array $externalIds = []): Builder
    {
        $available = fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, $indexableOnly);

        return Category::query()->visibleForDiscovery()
            ->with(['referenceEntry:id,kind,native_id,labels,description,description_labels,icon_code,default_icon_code', 'coverImage.asset'])
            ->withAggregate(['referenceEntry as discovery_sort_order' => fn (Builder $entry) => $entry->where('sort_order', '>', 0)], 'sort_order')
            ->where(static fn (Builder $entries) => $entries->whereHas('listedJobs', $available)->orWhereIn('id', $externalIds))->withCount(['listedJobs as jobs_count' => $available]);
    }

    /**
     * Read both navigation levels as sets. Test legacy title matches only
     * for the branches that use them. Check catalog occupations by the
     * canonical profession attached to a published vacancy.
     *
     * @return iterable<array{kind: JobDiscoveryKind, id: int}>
     */
    public function sitemapNodes(): iterable
    {
        $roles = static fn (Builder $entries) => $entries->where('kind', JobDiscoveryKind::Professions)
            ->where('active', true)->where(self::legacyProfession(...));
        $categories = Category::query()->visibleForDiscovery()->select('id')
            ->whereHas('listedJobs', static fn (Builder $jobs) => $jobs->availableForDiscovery(true))
            ->withAggregate(['referenceEntry as legacy_parent' => static fn (Builder $parent) => $parent->whereHas('children', $roles)], 'id');
        foreach ($categories->orderBy('id')->cursor() as $category) {
            yield ['kind' => JobDiscoveryKind::Categories, 'id' => $category->id];
            $parent = $category->getAttribute('legacy_parent');
            if ($parent !== null) {
                $direct = $this->categoryBranches((int) $parent, ['category_id' => $category->id], true);
                yield from $this->professionNodes($direct);
            }
        }

        $entry = new ReferenceEntry;
        $branches = $entry->newQuery()->where('kind', JobDiscoveryKind::Subcategories)->where('active', true)
            ->whereHas('parent', static fn (Builder $parent) => $parent->where('kind', JobDiscoveryKind::Categories)->where('active', true))
            ->whereHas('parentCategoryJobs', static fn (Builder $jobs) => self::inSubcategory($jobs->availableForDiscovery(true), $entry))
            ->select('id')->withAggregate('parent as category_id', 'native_id')
            ->withExists(['children as legacy_roles' => $roles]);
        foreach ($branches->orderBy('id')->cursor() as $branch) {
            yield ['kind' => JobDiscoveryKind::Subcategories, 'id' => $branch->id];
            if ($branch->getAttribute('legacy_roles')) {
                $filters = ['category_id' => $branch->getAttribute('category_id'), 'subcategory_id' => $branch->id];
                yield from $this->professionNodes($this->branches(JobDiscoveryKind::Professions, $branch->id, $filters, true));
            }
        }

        $catalog = ReferenceEntry::query()->where('kind', JobDiscoveryKind::Professions)->where('active', true)
            ->withoutInactiveAncestors()
            ->whereHas('professionJobs', static fn (Builder $jobs) => $jobs->availableForDiscovery(true));
        yield from $this->professionNodes($catalog);
    }

    /**
     * @param  Builder<ReferenceEntry>  $roles
     * @return iterable<array{kind: JobDiscoveryKind, id: int}>
     */
    private function professionNodes(Builder $roles): iterable
    {
        foreach ($roles->where('kind', JobDiscoveryKind::Professions)->select('id')->orderBy('id')->cursor() as $role) {
            yield ['kind' => JobDiscoveryKind::Professions, 'id' => $role->id];
        }
    }

    /** @param Builder<JobListing> $jobs */
    private static function inSubcategory(Builder $jobs, ReferenceEntry $entry): void
    {
        $jobs->whereHas('jobFormDetails', static fn (Builder $form) => $form->whereColumn('subcategory_id', $entry->getQualifiedKeyName()));
    }

    /** @return Builder<ReferenceEntry> */
    public function categoryBranches(int $registryId, array $filters, bool $indexableOnly = false, array $externalIds = []): Builder
    {
        $entry = new ReferenceEntry;
        $branches = $this->entries([JobDiscoveryKind::Subcategories, JobDiscoveryKind::Professions], $registryId);
        $titles = JobSearchFilters::professionTitles(clone $branches);
        $matching = $this->matchingJobs(function (Builder $jobs) use ($entry, $titles): void {
            $jobs->where(function (Builder $matches) use ($entry, $titles): void {
                $matches->where(static fn (Builder $subcategories) => self::inSubcategory(
                    $subcategories->where($entry->qualifyColumn('kind'), JobDiscoveryKind::Subcategories), $entry
                ));
                $matches->orWhere(function (Builder $professions) use ($entry, $titles): void {
                    $professions->where($entry->qualifyColumn('kind'), JobDiscoveryKind::Professions);
                    JobSearchFilters::matchProfessionTitles($professions, $titles, $entry->getQualifiedKeyName());
                });
            });
        }, $filters, $indexableOnly);

        return $branches->where(static fn (Builder $entries) => $entries->whereHas('parentCategoryJobs', $matching)->orWhereIn('id', $externalIds))
            ->withCount(['parentCategoryJobs as jobs_count' => $matching]);
    }

    /** @return Builder<ReferenceEntry> */
    public function branches(JobDiscoveryKind $kind, int $parentId, array $filters, bool $indexableOnly = false, array $externalIds = []): Builder
    {
        if ($kind === JobDiscoveryKind::Subcategories) {
            return $this->categoryBranches($parentId, $filters, $indexableOnly, $externalIds)->where('kind', $kind);
        }

        $branches = $this->entries([$kind], $parentId);
        $titles = JobSearchFilters::professionTitles(clone $branches);
        $matching = $this->matchingJobs(
            fn (Builder $jobs) => JobSearchFilters::matchProfessionTitles($jobs, $titles, $branches->getModel()->getQualifiedKeyName()),
            $filters,
            $indexableOnly,
        );

        return $branches->where(static fn (Builder $entries) => $entries->whereHas('parentSubcategoryJobs', $matching)->orWhereIn('id', $externalIds))
            ->withCount(['parentSubcategoryJobs as jobs_count' => $matching]);
    }

    /**
     * @param  list<JobDiscoveryKind>  $kinds
     * @return Builder<ReferenceEntry>
     */
    private function entries(array $kinds, int $parentId): Builder
    {
        $iconColumns = 'id,kind,parent_id,icon_code,default_icon_code';

        return ReferenceEntry::query()->select([
            'id', 'kind', 'parent_id', 'name', 'labels', 'description', 'description_labels',
            'icon_code', 'default_icon_code', 'sort_order as discovery_sort_order',
        ])
            ->whereIn('kind', $kinds)->where('parent_id', $parentId)
            ->where(static fn (Builder $choices) => $choices->where('kind', JobDiscoveryKind::Subcategories)
                ->orWhere(self::legacyProfession(...)))
            ->where('active', true)->withoutInactiveAncestors()
            ->with(['parent:'.$iconColumns, 'parent.parent:'.$iconColumns, 'parent.parent.parent:'.$iconColumns]);
    }

    /**
     * @param  \Closure(Builder<JobListing>): void  $match
     * @return \Closure(Builder<JobListing>): void
     */
    private function matchingJobs(\Closure $match, array $filters, bool $indexableOnly): \Closure
    {
        $titles = isset($filters['profession_id'])
            ? JobSearchFilters::professionTitles(ReferenceEntry::query()->whereKey((int) $filters['profession_id']))
            : null;

        return function (Builder $jobs) use ($match, $filters, $indexableOnly, $titles): void {
            JobSearchFilters::apply(JobListing::constrainDiscovery($jobs, $indexableOnly), $filters, [
                'country' => null, 'region' => null, 'city' => null,
            ], $titles);
            $match($jobs);
        };
    }
}
