<?php

namespace App\Queries\JobCategories;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Normalizer;

/** Equal display names are a choice in the jobs picker, never a merger of taxonomy records. */
final class ProfessionNameGroups
{
    /**
     * @param  Builder<ReferenceEntry>  $entries
     * @param  Builder<ReferenceEntry>  $branch
     * @return array<int,list<int>>
     */
    public static function apply(Builder $entries, Builder $branch, string $locale, ?string $fallback, bool $search): array
    {
        $key = 'jobboard:profession-names:'.OccupationIndex::revision().':'.hash('sha256', json_encode([$locale, $fallback], JSON_THROW_ON_ERROR));
        $groups = Cache::remember($key, 300, static fn () => self::duplicates($locale, $fallback));
        if (! $groups) {
            return [];
        }

        // Restrict membership to visible branches. A translation, code or synonym may match just one member.
        $eligible = self::ids($branch, array_merge(...$groups));
        $matched = $search ? self::ids($entries, array_keys($eligible)) : $eligible;
        $hidden = $options = [];
        foreach ($groups as $group) {
            $members = array_values(array_filter($group, static fn (int $id) => isset($eligible[$id])));
            $matches = array_values(array_filter($members, static fn (int $id) => isset($matched[$id])));
            if (count($members) < 2 || ! $matches) {
                continue;
            }

            $visible = array_shift($matches);
            $options[$visible] = [$visible, ...array_diff($members, [$visible])];
            array_push($hidden, ...$matches);
        }
        if ($hidden) {
            $entries->whereNotIn($entries->getModel()->getQualifiedKeyName(), $hidden);
        }

        return $options;
    }

    /** @param  Builder<ReferenceEntry>  $query */
    private static function ids(Builder $query, array $ids): array
    {
        $key = $query->getModel()->getKeyName();

        return array_fill_keys((clone $query)->reorder()->select($key)->whereKey($ids)->pluck($key)->all(), true);
    }

    /** @return list<list<int>> */
    private static function duplicates(string $locale, ?string $fallback): array
    {
        $groups = [];
        $entries = ReferenceEntry::query()->where('kind', 'professions')->where('active', true)
            ->select(['id', 'name', 'labels'])->lazyById(500);
        foreach ($entries as $entry) {
            $label = Str::squish(ReferenceCatalog::label($entry, $locale, $fallback, 'professions'));
            $key = mb_strtolower(Normalizer::normalize($label) ?: $label);
            // Prefer a capitalized title, then the oldest ID. Keep accents and punctuation significant.
            $groups[$key][preg_match('/^\p{Lu}/u', $label) ? 0 : 1][] = $entry->id;
        }
        $duplicates = [];
        foreach ($groups as $forms) {
            $ids = [...($forms[0] ?? []), ...($forms[1] ?? [])];
            if (count($ids) > 1) {
                $duplicates[] = $ids;
            }
        }

        return $duplicates;
    }
}
