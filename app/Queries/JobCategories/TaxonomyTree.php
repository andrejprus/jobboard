<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Enums\JobCategories\ReferenceKind;
use App\Filters\JobCategories\OccupationSearch;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class TaxonomyTree
{
    private const BRANCHES = [
        ReferenceKind::Categories, ReferenceKind::Subcategories, ReferenceKind::Professions, ReferenceKind::Positions,
    ];

    public function __construct(private TaxonomyQuality $quality) {}

    /**
     * @param  list<string>  $locales
     * @return LengthAwarePaginator<int,ReferenceEntry>
     */
    public function page(?int $parentId, ?string $search, ?string $issue, string $locale, array $locales, int $size, int $page): LengthAwarePaginator
    {
        $entries = $issue !== null ? $this->quality->entries($issue, $locales) : $this->branch($parentId, filled($search));
        if (filled($search)) {
            OccupationSearch::apply($entries, (string) $search);
        }
        $entries->with('parent.parent.parent')
            ->withMin(['occupationTerms as local_order' => static fn (Builder $terms) => $terms->where('locale', $locale)], 'sort_key')
            ->orderBy('sort_order')->orderBy('local_order')->orderBy('name')->orderBy('id');
        $results = $entries->paginate($size, page: $page);
        $items = $results->getCollection();
        $available = static fn ($jobs) => $jobs->availableForDiscovery();
        $items->where('kind', ReferenceKind::Categories->value)->loadCount([
            'children as branches_count' => static fn ($children) => $children->where('kind', ReferenceKind::Subcategories),
            'categoryJobs as jobs_count' => $available,
        ]);
        $items->where('kind', ReferenceKind::Subcategories->value)->loadCount(['subcategoryJobs as jobs_count' => $available]);
        $items->whereIn('kind', [ReferenceKind::Categories->value, ReferenceKind::Subcategories->value])->loadCount([
            'professions',
            'incomingLinks as secondary_count' => static fn ($links) => $links->where('enabled', true)->where('kind', Link::Category)
                ->whereHas('occupation', static fn (Builder $occupation) => $occupation->where('kind', ReferenceKind::Professions)
                    ->where(static fn (Builder $branch) => $branch->whereNull('parent_id')
                        ->orWhereColumn($branch->qualifyColumn('parent_id'), '<>', $links->qualifyColumn('reference_id')))),
        ]);
        $items->where('kind', ReferenceKind::Professions->value)->loadCount([
            'specializations', 'professionJobs as jobs_count' => $available,
            'incomingLinks as narrower_count' => static fn ($links) => $links->where('enabled', true)->where('kind', Link::Broader)
                ->whereRelation('occupation', 'kind', ReferenceKind::Professions),
        ]);
        $items->where('kind', ReferenceKind::Positions->value)->loadCount(['specializationJobs as jobs_count' => $available]);

        return $results;
    }

    /** @return Builder<ReferenceEntry> */
    private function branch(?int $parentId, bool $search): Builder
    {
        $query = ReferenceEntry::query();
        if ($parentId === null) {
            return $search ? $query->whereIn('kind', self::BRANCHES) : $query->where('kind', ReferenceKind::Categories);
        }
        $parent = ReferenceEntry::query()->whereIn('kind', self::BRANCHES)->findOrFail($parentId, ['id', 'kind']);

        return match ($parent->kind) {
            ReferenceKind::Categories->value => $query->whereIn('kind', [ReferenceKind::Subcategories, ReferenceKind::Professions])->inOccupationBranch($parentId),
            ReferenceKind::Subcategories->value => $query->where('kind', ReferenceKind::Professions)->inOccupationBranch($parentId),
            ReferenceKind::Professions->value => $query->specializesOccupation($parentId),
            default => abort(404),
        };
    }
}
