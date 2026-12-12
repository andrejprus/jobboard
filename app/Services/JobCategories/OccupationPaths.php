<?php

namespace App\Services\JobCategories;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;

final class OccupationPaths
{
    /** @return list<int> */
    public static function categoryIds(ReferenceEntry $profession): array
    {
        $ids = [];
        foreach (self::branches($profession) as [$category]) {
            $ids[$category->native_id] = (int) $category->native_id;
        }

        return array_values($ids);
    }

    /** @return list<array{category_id:int,category_key:string,category_name:string,subcategory_id:?int,subcategory_code:?string,subcategory_name:?string}> */
    public static function for(ReferenceEntry $profession, string $locale, ?int $parentId = null): array
    {
        $paths = [];
        foreach (self::branches($profession) as $entryId => [$category, $branch]) {
            if ($parentId && $parentId !== $entryId && $parentId !== $category->id) {
                continue;
            }

            $paths[$entryId] = [
                'category_id' => (int) $category->native_id,
                'category_key' => $category->code,
                'category_name' => ReferenceCatalog::label($category, $locale),
                'subcategory_id' => $branch?->id,
                'subcategory_code' => $branch?->code,
                'subcategory_name' => $branch ? ReferenceCatalog::label($branch, $locale) : null,
            ];
        }

        return array_values($paths);
    }

    /** @return \Generator<int, array{ReferenceEntry, ?ReferenceEntry}> */
    private static function branches(ReferenceEntry $profession): \Generator
    {
        foreach ([$profession->getRelation('parent'), ...$profession->getRelation('secondaryBranches')] as $entry) {
            if (! $entry?->active) {
                continue;
            }

            $branch = $entry->kind === ReferenceKind::Subcategories->value ? $entry : null;
            $category = $branch ? $branch->getRelation('parent') : $entry;
            if (! $category?->active || $category->kind !== ReferenceKind::Categories->value || ! $category->native_id) {
                continue;
            }
            yield $entry->id => [$category, $branch];
        }
    }
}
