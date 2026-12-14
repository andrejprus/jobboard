<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Builder;

/** Match the same paths in the database and in the localised response. */
final readonly class ProfessionSelection
{
    /** @var array<int, int> Registration ID to native ID of each complete category. */
    private array $roots;

    /**
     * @param  list<int>  $categoryIds
     * @param  list<int>  $subcategoryIds
     */
    public function __construct(array $categoryIds, private array $subcategoryIds)
    {
        // The jobs picker also sends the categories of individually selected branches.
        $this->roots = $categoryIds === [] ? [] : ReferenceEntry::query()
            ->where('kind', ReferenceKind::Categories)->where('active', true)
            ->whereIn('native_id', $categoryIds)
            ->when($subcategoryIds, static fn (Builder $roots) => $roots->whereDoesntHave('children',
                static fn (Builder $children) => $children->whereKey($subcategoryIds)))
            ->pluck('native_id', 'id')->all();
    }

    /** @return Builder<ReferenceEntry> */
    public function parents(?int $parentId): Builder
    {
        $roots = array_keys($this->roots);

        return ReferenceEntry::query()->where('active', true)->withoutInactiveAncestors()
            ->where(fn (Builder $paths) => $paths->whereKey($roots)
                ->orWhere(fn (Builder $branches) => $branches->where('kind', ReferenceKind::Subcategories)
                    ->where(fn (Builder $selected) => $selected->whereKey($this->subcategoryIds)->orWhereIn('parent_id', $roots))))
            ->when($parentId !== null, static fn (Builder $paths) => $paths->where(
                static fn (Builder $parent) => $parent->whereKey($parentId)->orWhere('parent_id', $parentId)))
            ->select('id');
    }

    /** @param array{category_id:int,subcategory_id:?int} $path */
    public function contains(array $path): bool
    {
        return in_array($path['category_id'], $this->roots, true)
            || in_array($path['subcategory_id'], $this->subcategoryIds, true);
    }
}
