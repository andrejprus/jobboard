<?php

namespace App\Rules\Jobs;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Skills\Skill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class JobTaxonomyFilters
{
    /** @return list<int> */
    public static function ids(array $filters, string $single): array
    {
        $items = (array) ($filters[$single.'s'] ?? []);
        if (isset($filters[$single])) {
            $items[] = $filters[$single];
        }

        return array_values(array_unique(array_map(intval(...), $items)));
    }

    /**
     * Validate all saved filters in bounded batches. Never drop a stale criterion and
     * silently turn a subscription into a wider search.
     *
     * @param  array<int,array<string,mixed>>  $selections
     * @return array<int,string> First invalid field by original selection index.
     */
    public static function invalid(array $selections): array
    {
        $categories = $references = $skills = $specializations = [];
        foreach ($selections as $filters) {
            array_push($categories, ...self::ids($filters, 'category_id'));
            array_push($references, ...self::ids($filters, 'subcategory_id'), ...self::ids($filters, 'profession_id'));
            array_push($skills, ...(array) ($filters['skills'] ?? []));
            if (isset($filters['specialization_id'])) {
                $specializations[] = (int) $filters['specialization_id'];
            }
        }
        $active = $categories ? Category::query()->visibleForDiscovery()->whereKey(array_unique($categories))->pluck('id')->flip() : collect();
        $availableSkills = $skills ? Skill::query()->visibleForDiscovery()->whereKey(array_unique($skills))->pluck('id')->flip() : collect();

        $ids = array_unique([...$references, ...$specializations]);
        $entries = $ids ? ReferenceEntry::query()->whereKey($ids)->where('active', true)->withoutInactiveAncestors()
            ->with(['parent:id,kind,native_id,parent_id', 'parent.parent:id,kind,native_id',
                'secondaryBranches' => static fn ($paths) => $paths->where('active', true)->withoutInactiveAncestors()
                    ->with('parent:id,native_id')])
            ->when($specializations !== [], static fn (Builder $items) => $items->with(['outgoingLinks' => static fn ($links) => $links
                ->where('kind', Link::Broader)->where('enabled', true)->whereRelation('reference', 'kind', ReferenceKind::Professions)
                ->whereHas('reference', static fn (Builder $reference) => $reference->where('active', true)->withoutInactiveAncestors())]))
            ->get(['id', 'kind', 'parent_id', 'native_id'])->keyBy('id') : collect();

        $invalid = [];
        foreach ($selections as $index => $filters) {
            $field = self::check($filters, $active, $availableSkills, $entries);
            if ($field !== null) {
                $invalid[$index] = $field;
            }
        }

        return $invalid;
    }

    /**
     * @param  Collection<int,int>  $categories
     * @param  Collection<int,int>  $skills
     * @param  Collection<int,ReferenceEntry>  $entries
     */
    private static function check(array $filters, Collection $categories, Collection $skills, Collection $entries): ?string
    {
        $roots = self::ids($filters, 'category_id');
        $branches = self::ids($filters, 'subcategory_id');
        $roles = self::ids($filters, 'profession_id');
        if (! $categories->has($roots)) {
            return isset($filters['category_ids']) ? 'category_ids' : 'category_id';
        }
        if (! $skills->has((array) ($filters['skills'] ?? []))) {
            return 'skills';
        }
        $wholeRoots = array_fill_keys($roots, true);
        foreach ($branches as $id) {
            $branch = $entries->get($id);
            if ($branch?->kind !== ReferenceKind::Subcategories->value ||
                ($roots && ! in_array((int) $branch->parent?->native_id, $roots, true))) {
                return isset($filters['subcategory_ids']) ? 'subcategory_ids' : 'subcategory_id';
            }
            unset($wholeRoots[(int) $branch->parent?->native_id]);
        }
        foreach ($roles as $id) {
            $role = $entries->get($id);
            if ($role?->kind !== ReferenceKind::Professions->value || ! self::matchesPath($role, $wholeRoots, $branches)) {
                return isset($filters['profession_ids']) ? 'profession_ids' : 'profession_id';
            }
        }
        if (isset($filters['specialization_id'])) {
            $entry = $entries->get((int) $filters['specialization_id']);
            $parents = match ($entry?->kind) {
                ReferenceKind::Positions->value => $entry->parent?->kind === ReferenceKind::Professions->value ? [$entry->parent_id] : [],
                ReferenceKind::Professions->value => $entry->outgoingLinks->pluck('reference_id')->all(),
                default => [],
            };
            if (! $parents || ($roles && ! array_intersect($parents, $roles))) {
                return 'specialization_id';
            }
        }

        return null;
    }

    /**
     * @param  array<int,true>  $wholeRoots
     * @param  list<int>  $branches
     */
    private static function matchesPath(ReferenceEntry $profession, array $wholeRoots, array $branches): bool
    {
        if (! $wholeRoots && ! $branches) {
            return true;
        }

        foreach ([$profession->parent, ...$profession->secondaryBranches] as $entry) {
            if ($entry === null) {
                continue;
            }
            $root = $entry->kind === ReferenceKind::Categories->value ? $entry : $entry->parent;
            if (in_array($entry->id, $branches, true) || isset($wholeRoots[(int) $root?->native_id])) {
                return true;
            }
        }

        return false;
    }
}
