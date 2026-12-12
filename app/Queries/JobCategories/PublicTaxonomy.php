<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Enums\JobCategories\ReferenceKind;
use App\Filters\JobCategories\OccupationSearch;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class PublicTaxonomy
{
    public function category(int $nativeId): ReferenceEntry
    {
        return $this->visible()->where('kind', ReferenceKind::Categories)->where('native_id', $nativeId)
            ->withCount(['children' => fn (Builder $children) => $children->where('kind', ReferenceKind::Subcategories)->where('active', true),
                'categoryJobs as jobs_count' => self::available(...)])
            ->firstOrFail();
    }

    public function branch(int $nativeId, ?int $subcategoryId): int
    {
        $root = $this->visible()->where('kind', ReferenceKind::Categories)->where('native_id', $nativeId)->firstOrFail(['id']);
        if ($subcategoryId === null) {
            return $root->id;
        }

        return $root->children()->where('active', true)->where('kind', ReferenceKind::Subcategories)->findOrFail($subcategoryId)->id;
    }

    public function profession(int $id, string $locale): ReferenceEntry
    {
        return $this->visible()->where('kind', ReferenceKind::Professions)
            ->with(['secondaryBranches.parent', 'sourceRecords:id,reference_id,source,uri,classification_code,version',
                'synonyms' => static fn ($query) => $query->visible()->where('locale', $locale)->orderBy('name')->limit(40)])
            ->withCount(['professionJobs as jobs_count' => self::available(...)])
            ->findOrFail($id);
    }

    public function requireProfession(int $id): void
    {
        $this->visible()->where('kind', ReferenceKind::Professions)->findOrFail($id, ['id']);
    }

    /**
     * @return LengthAwarePaginator<int,ReferenceEntry>
     */
    public function related(int $profession, string $group, string $locale, int $perPage, int $page, ?int $specialization, ?string $search): LengthAwarePaginator
    {
        $this->requireProfession($profession);
        $subjects = [$profession];
        if ($specialization !== null) {
            $subjects[] = $this->visible()->specializesOccupation($profession)->findOrFail($specialization, ['id'])->id;
        }
        $query = $this->visible();
        $links = OccupationReferenceLink::query()->whereIn('occupation_id', $subjects);
        if ($group === 'related') {
            $links->relatedProfessions();
            $reverse = OccupationReferenceLink::query()->relatedProfessions()->whereIn('reference_id', $subjects);
            $query->where('kind', ReferenceKind::Professions)->whereKeyNot($subjects)
                ->where(static fn (Builder $matches) => $matches->whereIn('id', $links->select('reference_id'))
                    ->orWhereIn('id', $reverse->select('occupation_id')))
                ->withExists([
                    'incomingLinks as directly_related_from' => static fn (Builder $relation) => $relation->where('enabled', true)
                        ->where('kind', Link::Related)->whereIn('occupation_id', $subjects),
                    'outgoingLinks as directly_related_to' => static fn (Builder $relation) => $relation->where('enabled', true)
                        ->where('kind', Link::Related)->whereIn('reference_id', $subjects),
                    'outgoingLinks as narrower_occupation' => static fn (Builder $relation) => $relation->where('enabled', true)
                        ->where('kind', Link::Broader)->whereIn('reference_id', $subjects),
                ])
                ->with('secondaryBranches.parent');
        } else {
            $types = match ($group) {
                'skills' => [Link::EssentialSkill, Link::OptionalSkill],
                'certifications' => [Link::Certification],
                default => abort(404),
            };
            $query->where('kind', $group)->whereIn('id', $links->enabled()->whereIn('kind', $types)->select('reference_id'));
            if ($group === 'skills') {
                $query->withExists(['incomingLinks as essential' => fn (Builder $links) => $links->where('enabled', true)
                    ->whereIn('occupation_id', $subjects)->where('kind', Link::EssentialSkill)])->orderByDesc('essential');
            }
        }
        if (filled($search)) {
            OccupationSearch::apply($query, (string) $search);
        }

        return $query->withMin(['occupationTerms as local_order' => static fn (Builder $terms) => $terms->where('locale', $locale)], 'sort_key')
            ->orderBy('local_order')->orderBy('name')->orderBy('id')->paginate($perPage, page: $page);
    }

    /**
     * @param  Builder<JobListing>  $jobs
     * @return Builder<JobListing>
     */
    private static function available(Builder $jobs): Builder
    {
        return $jobs->availableForDiscovery();
    }

    /** @return Builder<ReferenceEntry> */
    private function visible(): Builder
    {
        return ReferenceEntry::query()->where('active', true)->withoutInactiveAncestors()->with('parent.parent.parent')
            ->withExists(['sourceRecords as lpk' => static fn (Builder $source) => $source->where('source', LpkDataset::SOURCE)]);
    }
}
