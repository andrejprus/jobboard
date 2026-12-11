<?php

namespace App\Queries\Seo;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;

final class ReferenceSeoCatalog
{
    public function skill(int $id): ?Skill
    {
        return $this->skills()->whereKey($id)->first();
    }

    public function skills(): Builder
    {
        return Skill::query()->visibleForDiscovery()
            ->whereHas('referenceEntry', fn (Builder $reference) => $reference->where('description', '<>', ''))
            ->whereHas('jobs', fn (Builder $jobs) => $jobs->available()->withIndexableEmployer())->with('referenceEntry');
    }

    public function position(int $id): ?ReferenceEntry
    {
        $position = $this->positions()->whereKey($id)->first();

        return $position !== null && $this->positionJobs($position)->exists() ? $position : null;
    }

    public function positions(): Builder
    {
        return ReferenceEntry::query()->where('kind', ReferenceKind::Positions)->where('active', true)
            ->whereHas('parent', fn (Builder $profession) => $profession->where('kind', ReferenceKind::Professions)->where('active', true))
            ->with('parent.parent.parent');
    }

    public function positionJobs(ReferenceEntry $position): Builder
    {
        [$categoryId, $names] = $this->positionIdentity($position);

        return JobListing::query()->available()->withIndexableEmployer()->whereNotNull('category_id')
            ->where('category_id', $categoryId)->whereIn('title', $names);
    }

    public function matchedPositions(): iterable
    {
        $positions = $this->positions();
        if (! $positions->exists()) {
            return;
        }
        $titles = [];
        foreach (JobListing::query()->available()->withIndexableEmployer()->whereNotNull('category_id')->select(['category_id', 'title'])->distinct()->cursor() as $job) {
            $titles[$job->category_id][$job->title] = true;
        }
        foreach ($positions->lazyById(256) as $position) {
            [$categoryId, $names] = $this->positionIdentity($position);
            if ($categoryId !== null && array_intersect_key($titles[$categoryId] ?? [], array_fill_keys($names, true)) !== []) {
                yield $position;
            }
        }
    }

    private function positionIdentity(ReferenceEntry $position): array
    {
        $category = $position->parent?->parent;
        if ($category?->active && $category?->kind === ReferenceKind::Subcategories->value) {
            $category = $category->parent;
        }
        $categoryId = $category?->active && $category?->kind === ReferenceKind::Categories->value ? $category->native_id : null;
        $labels = json_decode($position->labels ?? '{}', true);
        $names = array_values(array_filter([$position->name, ...array_values(is_array($labels) ? $labels : [])], 'filled'));

        return [$categoryId, $names];
    }

    public function relatedPositions(int $professionId, string $locale): array
    {
        return $this->positions()->where('parent_id', $professionId)->orderBy('sort_order')->orderBy('id')->lazyById(50)
            ->filter(fn (ReferenceEntry $position): bool => $this->positionJobs($position)->exists())
            ->take(12)->map(fn (ReferenceEntry $position): array => [
                'title' => ReferenceCatalog::label($position, $locale), 'path' => route('web.public.reference', ['referenceKind' => 'positions', 'entry' => $position->id], absolute: false),
            ])->values()->all();
    }
}
