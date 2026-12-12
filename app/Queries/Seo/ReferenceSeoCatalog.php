<?php

namespace App\Queries\Seo;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Queries\Jobs\JobDiscoveryTaxonomy;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

final class ReferenceSeoCatalog
{
    private const POSITION_BATCH = 32;

    public function skill(int $id): ?Skill
    {
        return $this->skills()->whereKey($id)->first();
    }

    /** @return Builder<Skill> */
    public function skills(): Builder
    {
        return Skill::query()->visibleForDiscovery()
            ->whereHas('referenceEntry', fn (Builder $reference) => $reference->where('description', '<>', ''))
            ->whereHas('jobs', fn (Builder $jobs) => $jobs->availableForDiscovery(true))->with('referenceEntry');
    }

    public function position(int $id): ?ReferenceEntry
    {
        $position = $this->positions()->whereKey($id)->first();

        return $position !== null && $this->positionJobs($position)->exists() ? $position : null;
    }

    /** @return Builder<ReferenceEntry> */
    public function positions(): Builder
    {
        return ReferenceEntry::query()->where('kind', ReferenceKind::Positions)->where('active', true)
            ->withoutInactiveAncestors()
            ->whereHas('parent', static fn (Builder $profession) => $profession->where('kind', ReferenceKind::Professions)
                ->where(JobDiscoveryTaxonomy::legacyProfession(...)))
            ->with('parent.parent.parent');
    }

    /** @return Builder<JobListing> */
    public function positionJobs(ReferenceEntry $position): Builder
    {
        [$categoryId, $names] = $this->positionIdentity($position);

        return JobListing::query()->availableForDiscovery(true)
            ->where(static fn (Builder $matches) => $matches
                ->whereHas('jobFormDetails', static fn (Builder $details) => $details
                    ->where('profession_id', $position->parent_id)->where('specialization_id', $position->id))
                ->orWhere(static fn (Builder $legacy) => $legacy->where(self::unclassified(...))
                    ->whereNotNull('category_id')->where('category_id', $categoryId)->whereIn('title', $names)));
    }

    /** @param Builder<JobListing> $jobs */
    private static function unclassified(Builder $jobs): void
    {
        $jobs->whereDoesntHave('jobFormDetails', static fn (Builder $details) => $details
            ->whereNotNull('profession_id')->orWhereNotNull('specialization_id'));
    }

    /** @return iterable<ReferenceEntry> */
    public function matchedPositions(?int $professionId = null): iterable
    {
        $parent = (new ReferenceEntry)->qualifyColumn('parent_id');
        $positions = $this->positions()
            ->withExists(['specializationJobs as assigned' => static fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, true)
                ->whereHas('jobFormDetails', static fn (Builder $details) => $details
                    ->whereColumn($details->getModel()->qualifyColumn('profession_id'), $parent))])
            ->when($professionId !== null, static fn (Builder $roles) => $roles->where('parent_id', $professionId)->orderBy('sort_order'))
            ->orderBy('id')->lazy(self::POSITION_BATCH);
        foreach ($positions->chunk(self::POSITION_BATCH) as $batch) {
            $candidates = $categoryIds = $titles = $matched = [];
            foreach ($batch as $position) {
                [$categoryId, $names] = $this->positionIdentity($position);
                if ($categoryId !== null) {
                    $candidates[] = [$position, $categoryId, $names];
                    if (! $position->getAttribute('assigned')) {
                        $categoryIds[$categoryId] = $categoryId;
                        $titles += array_fill_keys($names, true);
                    }
                }
            }
            foreach (array_chunk(array_keys($titles), 500) as $names) {
                $jobs = JobListing::query()->availableForDiscovery(true)->where(self::unclassified(...))
                    ->whereIn('category_id', array_values($categoryIds))
                    ->whereIn('title', $names)->select(['category_id', 'title'])->distinct();
                foreach ($jobs->cursor() as $job) {
                    $matched[$job->category_id][$job->title] = true;
                }
            }
            foreach ($candidates as [$position, $categoryId, $names]) {
                if ($position->getAttribute('assigned') || array_intersect_key($matched[$categoryId] ?? [], array_fill_keys($names, true)) !== []) {
                    yield $position;
                }
            }
        }
    }

    private function positionIdentity(ReferenceEntry $position): array
    {
        $category = $position->parent?->parent;
        if ($category?->active && $category->kind === ReferenceKind::Subcategories->value) {
            $category = $category->parent;
        }
        $categoryId = $category?->active && $category->kind === ReferenceKind::Categories->value ? $category->native_id : null;
        $labels = json_decode($position->labels ?? '{}', true);
        $names = array_values(array_filter([$position->name, ...array_values(is_array($labels) ? $labels : [])],
            static fn (mixed $name): bool => is_string($name) && trim($name) !== ''));

        return [$categoryId, $names];
    }

    public function relatedPositions(int $professionId, string $locale): array
    {
        return LazyCollection::make(fn () => $this->matchedPositions($professionId))
            ->take(12)->map(fn (ReferenceEntry $position): array => [
                'title' => ReferenceCatalog::label($position, $locale), 'path' => route('web.public.reference', ['referenceKind' => 'positions', 'entry' => $position->id], absolute: false),
            ])->values()->all();
    }
}
