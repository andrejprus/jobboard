<?php

namespace App\Queries\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobDiscoveryKind;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

final readonly class ExternalVacancyCounts
{
    public function __construct(
        private PartnerSearch $partners,
        private UztSearch $uzt,
        private UztGeography $municipalities,
    ) {}

    /** @return array<int,int> */
    public function places(JobDiscoveryKind $kind, array $filters = []): array
    {
        $totals = [];
        if (($filters['country_code'] ?? 'LT') === 'LT') {
            $scope = array_intersect_key($filters, array_flip(['category_id', 'subcategory_id', 'profession_id']));
            $totals = $this->municipalities->counts($scope ? $this->uzt->query($scope) : null)[$kind->value] ?? [];
        }

        $query = $this->partners->query($filters);
        if (! $query) {
            return $totals;
        }
        [$places, $key] = match ($kind) {
            JobDiscoveryKind::Countries => [Country::query(), 'country_id'],
            JobDiscoveryKind::Regions => [Region::query(), 'region_id'],
            JobDiscoveryKind::Cities => [City::query(), 'city_id'],
            default => throw new \LogicException('Expected a geographic directory.'),
        };
        $counts = self::counts($places->where('is_active', true), $query, $key, 'partnerVacancies');

        return $totals + $counts;
    }

    /**
     * Count each role once for each distinct path, even if an additional
     * branch and its primary branch both lead to the same category.
     *
     * @return array{categories: array<int,int>, subcategories: array<int,int>, professions: array<int,int>}
     */
    public function occupations(array $filters = []): array
    {
        $categories = $branches = $roles = [];
        $foreign = $this->partners->query($filters);
        if ($foreign && (clone $foreign)->exists()) {
            $partial = (clone $foreign)->whereNull('profession_id');
            $categories = self::counts(Category::query()->visibleForDiscovery(), (clone $partial)->whereNull('subcategory_id'), 'category_id', 'partnerVacancies');
            $branches = self::counts(ReferenceEntry::query()->where('kind', ReferenceKind::Subcategories)->where('active', true)
                ->withoutInactiveAncestors(), $partial, 'subcategory_id', 'partnerBranches');
            $roles = self::counts(ReferenceEntry::query(), $foreign, 'profession_id', 'partnerProfessions');
        }
        if ($local = $this->uzt->query($filters)) {
            foreach (self::counts(ReferenceEntry::query(), $local, 'profession_id', 'uztVacancies') as $id => $count) {
                $roles[$id] = ($roles[$id] ?? 0) + $count;
            }
        }
        $partialBranches = $branches;
        $professions = [];
        if ($branches || $roles) {
            $ids = [...array_keys($branches), ...array_keys($roles)];
            $entries = ReferenceEntry::query()->whereKey($ids)->where('active', true)->withoutInactiveAncestors()
                ->with(['parent:id,parent_id,kind,native_id', 'parent.parent:id,native_id,kind',
                    'secondaryBranches' => static fn ($paths) => $paths
                        ->select($paths->getModel()->qualifyColumns(['id', 'parent_id', 'kind', 'native_id']))
                        ->where('active', true)->withoutInactiveAncestors()->with('parent:id,native_id,kind')])
                ->select(['id', 'parent_id', 'kind'])->lazyById(1600);
            foreach ($entries as $entry) {
                $role = $entry->kind === ReferenceKind::Professions->value;
                if ($role) {
                    $professions[$entry->id] = $roles[$entry->id];
                }
                $count = $role ? $roles[$entry->id] : $partialBranches[$entry->id];
                $paths = $role ? [$entry->parent, ...$entry->secondaryBranches] : [$entry];
                $roots = $children = [];
                foreach ($paths as $path) {
                    if ($path?->kind === ReferenceKind::Subcategories->value) {
                        $children[$path->id] = true;
                        $path = $path->parent;
                    }
                    if ($path?->kind === ReferenceKind::Categories->value && $path->native_id) {
                        $roots[$path->native_id] = true;
                    }
                }
                foreach (array_keys($roots) as $root) {
                    $categories[$root] = ($categories[$root] ?? 0) + $count;
                }
                if ($role) {
                    foreach (array_keys($children) as $branch) {
                        $branches[$branch] = ($branches[$branch] ?? 0) + $count;
                    }
                }
            }
        }

        return ['categories' => $categories, 'subcategories' => $branches, 'professions' => $professions];
    }

    /**
     * Aggregate on indexed foreign keys. Only dictionary identifiers and
     * their totals leave the database, never the full vacancy feed.
     *
     * @param  Builder<PartnerVacancy>|Builder<UztVacancy>  $matches
     * @return array<int,int>
     */
    private static function counts(Builder $entries, Builder $matches, string $key, string $relation): array
    {
        $ids = (clone $matches)->whereNotNull($key)->select($key)->distinct();
        $available = static fn (Builder $query) => $query->whereIn($query->getModel()->getQualifiedKeyName(), (clone $matches)->select('id'));

        return $entries->whereIn($entries->getModel()->getQualifiedKeyName(), $ids)->select('id')
            ->withCount([$relation.' as vacancies_count' => $available])
            ->pluck('vacancies_count', 'id')->all();
    }

    /**
     * Include the strongest local candidates and every matching external
     * candidate before ranking by the combined number of jobs.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  array<int,int>  $totals
     * @return Collection<int,T>
     */
    public static function top(Builder $query, array $totals, int $size = 8): Collection
    {
        $local = (clone $query)->orderByDesc('jobs_count')->orderBy('id')->limit($size)->get();
        if (! $totals) {
            return $local;
        }
        $keys = array_diff(array_keys($totals), $local->modelKeys());
        if ($keys) {
            $local = $local->merge($query->whereKey($keys)->get());
        }

        return self::ranked($local, $totals)->take($size)->values();
    }

    /**
     * @template T of Model
     *
     * @param  Collection<int,T>  $entries
     * @param  array<int,int>  $totals
     * @return Collection<int,T>
     */
    public static function ranked(Collection $entries, array $totals): Collection
    {
        foreach ($entries as $entry) {
            $entry->setAttribute('jobs_count', (int) $entry->getAttribute('jobs_count') + ($totals[$entry->getKey()] ?? 0));
        }

        return $entries->sortByDesc('jobs_count')->values();
    }
}
