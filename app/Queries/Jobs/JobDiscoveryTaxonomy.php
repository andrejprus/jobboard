<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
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
            ->withoutInactiveAncestors()->with('parent.parent.parent');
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
    public function categories(bool $indexableOnly): Builder
    {
        $available = fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, $indexableOnly);

        return Category::query()->visibleForDiscovery()
            ->with(['referenceEntry:id,kind,native_id,labels,description,description_labels,icon_code,default_icon_code', 'coverImage.asset'])
            ->withAggregate(['referenceEntry as discovery_sort_order' => fn (Builder $entry) => $entry->where('sort_order', '>', 0)], 'sort_order')
            ->whereHas('jobs', $available)->withCount(['jobs' => $available]);
    }

    /** @return Builder<ReferenceEntry> */
    public function categoryBranches(int $registryId, array $filters, bool $indexableOnly = false): Builder
    {
        $entry = new ReferenceEntry;
        $branches = $this->entries([JobDiscoveryKind::Subcategories, JobDiscoveryKind::Professions], $registryId);
        $titles = JobSearchFilters::professionTitles(clone $branches);
        $matching = $this->matchingJobs(function (Builder $jobs) use ($entry, $titles): void {
            $jobs->where(function (Builder $matches) use ($entry, $titles): void {
                $matches->where(fn (Builder $subcategories) => $subcategories
                    ->where($entry->qualifyColumn('kind'), JobDiscoveryKind::Subcategories)
                    ->whereHas('jobFormDetails', fn (Builder $form) => $form->whereColumn('data->subcategory_id', $entry->getQualifiedKeyName())));
                $matches->orWhere(function (Builder $professions) use ($entry, $titles): void {
                    $professions->where($entry->qualifyColumn('kind'), JobDiscoveryKind::Professions);
                    JobSearchFilters::matchProfessionTitles($professions, $titles, $entry->getQualifiedKeyName());
                });
            });
        }, $filters, $indexableOnly);

        return $branches->whereHas('parentCategoryJobs', $matching)
            ->withCount(['parentCategoryJobs as jobs_count' => $matching]);
    }

    /** @return Builder<ReferenceEntry> */
    public function branches(JobDiscoveryKind $kind, int $parentId, array $filters, bool $indexableOnly = false): Builder
    {
        if ($kind === JobDiscoveryKind::Subcategories) {
            return $this->categoryBranches($parentId, $filters, $indexableOnly)->where('kind', $kind);
        }

        $branches = $this->entries([$kind], $parentId);
        $titles = JobSearchFilters::professionTitles(clone $branches);
        $matching = $this->matchingJobs(
            fn (Builder $jobs) => JobSearchFilters::matchProfessionTitles($jobs, $titles, $branches->getModel()->getQualifiedKeyName()),
            $filters,
            $indexableOnly,
        );

        return $branches->whereHas('parentSubcategoryJobs', $matching)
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
