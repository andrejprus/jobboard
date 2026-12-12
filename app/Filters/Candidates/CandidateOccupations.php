<?php

namespace App\Filters\Candidates;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Filters\JobCategories\OccupationSearch;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Users\User;
use App\Services\JobCategories\OccupationIndex;
use Closure;
use Illuminate\Database\Eloquent\Builder;

final class CandidateOccupations
{
    /** @param Builder<User> $candidates */
    public static function byText(Builder $candidates, string $text, bool $lpkOnly = false): void
    {
        // The outer relation enforces visibility of the selection and its complete path.
        // Rechecking every ancestor for each term risks exhausting SQLite's parser stack.
        $catalog = ReferenceEntry::query()->whereIn('kind', [...OccupationIndex::KINDS, 'positions'])
            ->where('active', true);
        if ($lpkOnly) {
            $catalog->fromLpk();
        }
        OccupationSearch::apply($catalog, $text);
        self::inBranch($candidates, $catalog);
    }

    /** @param Builder<User> $candidates */
    public static function byCode(Builder $candidates, string $kind, string $code): void
    {
        $catalog = ReferenceEntry::query()->where('kind', $kind)->where('code', $code)
            ->where('active', true)->withoutInactiveAncestors();
        self::inBranch($candidates, $catalog, $kind);
    }

    /**
     * @param  Builder<User>  $candidates
     * @param  Builder<ReferenceEntry>  $catalog
     */
    private static function inBranch(Builder $candidates, Builder $catalog, ?string $kind = null): void
    {
        $profiles = Profile::query()->whereColumn('user_id', $candidates->getModel()->getQualifiedKeyName())
            ->whereHas('visibleOccupations', self::branch($catalog->select('id'), $kind));
        $candidates->whereExists($profiles->select('user_id'));
    }

    /** @param Builder<Profile> $profiles */
    public static function matching(Builder $profiles, ReferenceEntry $target): void
    {
        $profiles->whereHas('visibleOccupations', self::branch([$target->id], $target->kind));
    }

    /** @param Builder<Profile> $profiles */
    public static function related(Builder $profiles, ReferenceEntry $target): void
    {
        $links = OccupationReferenceLink::query()->relatedProfessions();
        $profiles->whereHas('visibleOccupations', static function (Builder $choices) use ($links, $target): void {
            $id = $choices->getModel()->getQualifiedKeyName();
            $choices->where('kind', 'professions')->where(static fn (Builder $linked) => $linked
                ->whereIn($id, (clone $links)->where('occupation_id', $target->id)->select('reference_id'))
                ->orWhereIn($id, (clone $links)->where('reference_id', $target->id)->select('occupation_id')));
        });
    }

    /**
     * @param  Builder<ReferenceEntry>|list<int>  $matched
     * @return Closure(Builder<ReferenceEntry>): Builder<ReferenceEntry>
     */
    private static function branch(Builder|array $matched, ?string $kind): Closure
    {
        return static fn (Builder $choices) => $choices->where(static function (Builder $path) use ($matched, $kind): void {
            $path->whereIn($path->getModel()->getQualifiedKeyName(), $matched);
            if ($kind !== 'professions') {
                $path->orWhereIn('parent_id', $matched);
            }
            if ($kind === null || $kind === 'categories') {
                $path->orWhereIn('parent_id', ReferenceEntry::query()->where('kind', 'subcategories')
                    ->whereIn('parent_id', $matched)->select('id'));
            }
            if (in_array($kind, ['categories', 'subcategories'], true)) {
                $links = OccupationReferenceLink::query()->enabled()->where('kind', OccupationLinkKind::Category)
                    ->whereHas('reference', static fn (Builder $branch) => $branch->where('active', true)
                        ->where(static fn (Builder $choices) => $choices->whereIn($choices->getModel()->getQualifiedKeyName(), $matched)
                            ->when($kind === 'categories', static fn (Builder $roots) => $roots
                                ->orWhere(static fn (Builder $children) => $children->where('kind', 'subcategories')->whereIn('parent_id', $matched)))))
                    ->select('occupation_id');
                $path->orWhereIn($path->getModel()->getQualifiedKeyName(), $links);
            }
        });
    }
}
