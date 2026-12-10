<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Jobs\JobListing;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class JobDiscoveryTaxonomy
{
    public function __construct(private ReferenceCatalog $references) {}

    /** @return list<array{kind: JobDiscoveryKind, entry: object}> */
    public function hierarchy(JobDiscoveryKind $kind, int $id, bool $registryId = false): array
    {
        $entry = $this->entry($kind, $id, $registryId);
        $ancestors = match ($kind) {
            JobDiscoveryKind::Professions => match ($entry->parent_kind) {
                'categories' => $this->hierarchy(JobDiscoveryKind::Categories, (int) $entry->parent_id, registryId: true),
                'subcategories' => $this->hierarchy(JobDiscoveryKind::Subcategories, (int) $entry->parent_id),
                default => abort(404),
            },
            JobDiscoveryKind::Subcategories => $this->hierarchy(JobDiscoveryKind::Categories, (int) $entry->parent_id, registryId: true),
            default => [],
        };

        return [...$ancestors, ['kind' => $kind, 'entry' => $entry]];
    }

    private function entry(JobDiscoveryKind $kind, int $id, bool $registryId): object
    {
        $table = $kind === JobDiscoveryKind::Categories && ! $registryId ? 'native' : 'registry';

        return $this->references->entries($kind->value)->where("{$table}.id", $id)->first()
            ?? abort(404);
    }

    /** @return list<array{kind: JobDiscoveryKind, entry: object}> */
    public function listingHierarchy(int $categoryId, ?int $subcategoryId): array
    {
        $category = $this->references->entries(JobDiscoveryKind::Categories->value)->where('native.id', $categoryId)->first();
        if ($category === null) {
            return [];
        }

        $hierarchy = [['kind' => JobDiscoveryKind::Categories, 'entry' => $category]];
        if ($subcategoryId !== null && $category->registry_id !== null) {
            $subcategory = $this->references->entries(JobDiscoveryKind::Subcategories->value)
                ->where('registry.id', $subcategoryId)->where('registry.parent_id', $category->registry_id)->first();
            if ($subcategory !== null) {
                $hierarchy[] = ['kind' => JobDiscoveryKind::Subcategories, 'entry' => $subcategory];
            }
        }

        return $hierarchy;
    }

    public function categoryBranches(int $registryId, array $filters): Builder
    {
        $columns = ['entry.id', 'entry.name', 'entry.labels', 'entry.description', 'entry.description_labels', 'entry.sort_order', 'jobs_count'];
        $subcategories = $this->branches(JobDiscoveryKind::Subcategories, $registryId, $filters)
            ->select($columns)->selectRaw('? AS kind', [JobDiscoveryKind::Subcategories->value]);
        $professions = $this->branches(JobDiscoveryKind::Professions, $registryId, $filters)
            ->select($columns)->selectRaw('? AS kind', [JobDiscoveryKind::Professions->value]);

        return DB::query()->fromSub($subcategories->unionAll($professions), 'entry');
    }

    public function branches(JobDiscoveryKind $kind, ?int $parentId, array $filters): Builder
    {
        $entries = $this->references->entries($kind->value)
            ->when($parentId !== null, fn (Builder $query) => $query->where('registry.parent_id', $parentId))
            ->reorder();
        $available = JobSearchFilters::apply(JobListing::query()->available(), $filters, [
            'country' => null, 'region' => null, 'city' => null,
        ])->toBase();
        $query = DB::query()->fromSub($entries, 'entry')->select('entry.*');

        if ($kind === JobDiscoveryKind::Professions) {
            $matching = $available->selectRaw('COUNT(*)')->whereExists(fn (Builder $titles) => JobSearchFilters::professionTitles($titles, 'entry.id'));
            $counted = $query->selectSub($matching, 'jobs_count');

            return DB::query()->fromSub($counted, 'entry')->where('jobs_count', '>', 0);
        }

        $counts = $kind === JobDiscoveryKind::Categories
            ? $available->selectRaw('job_listings.category_id AS entry_id, COUNT(*) AS jobs_count')->groupBy('entry_id')
            : $available->join('job_form_details', 'job_form_details.job_id', '=', 'job_listings.id')
                ->selectRaw("CAST(json_extract(job_form_details.data, '$.subcategory_id') AS INTEGER) AS entry_id, COUNT(*) AS jobs_count")
                ->groupBy('entry_id');

        return $query->joinSub($counts, 'counts', 'counts.entry_id', '=', 'entry.id')->addSelect('counts.jobs_count');
    }
}
