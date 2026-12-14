<?php

namespace App\Observers\JobCategories;

use App\Models\JobCategories\OccupationBranch;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Validation\ValidationException;

final readonly class OccupationObserver
{
    public function __construct(private OccupationIndex $index) {}

    public function saving(ReferenceEntry $entry): void
    {
        if (! in_array($entry->kind, OccupationIndex::INDEXED, true)) {
            return;
        }

        if (($entry->kind === 'categories' && $entry->parent_id !== null)
            || ($entry->kind === 'subcategories' && ($entry->parent_id === null
                || ($entry->isDirty('parent_id') && ! ReferenceEntry::query()->whereKey($entry->parent_id)->where('kind', 'categories')->exists())))) {
            throw ValidationException::withMessages(['parent_id' => __('jobboard_validation.reference_parent')]);
        }

        if ($entry->exists && $entry->isDirty(['kind', 'code', 'parent_id', 'native_id', 'labels'])
            && ReferenceEntry::query()->whereKey($entry->id)->fromLpk()->exists()) {
            if ($entry->isDirty(['kind', 'code', 'parent_id', 'native_id'])) {
                throw ValidationException::withMessages(['parent_id' => __('jobboard_validation.occupation_branch')]);
            }
            $original = json_decode($entry->getRawOriginal('labels') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $proposed = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            if ($entry->kind !== 'categories' && isset($proposed['lt']) && ($original['lt'] ?? null) !== $proposed['lt']) {
                throw ValidationException::withMessages(['labels.lt' => __('jobboard_validation.occupation_branch')]);
            }
        }
        if ($entry->isDirty('labels')) {
            $entry->forceFill(['search_terms' => OccupationIndex::terms(json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR))]);
        }
    }

    public function saved(ReferenceEntry $entry): void
    {
        if (! in_array($entry->kind, OccupationIndex::INDEXED, true)) {
            return;
        }
        if ($entry->kind === 'subcategories' && ($entry->wasRecentlyCreated || $entry->wasChanged('parent_id'))) {
            OccupationBranch::query()->insertOrIgnore(['subcategory_id' => $entry->id, 'category_id' => $entry->parent_id]);
        }
        if ($entry->wasRecentlyCreated || $entry->wasChanged(['labels', 'name'])) {
            $labels = array_filter(json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR), is_string(...));
            $entry->occupationTerms()->whereNotIn('locale', array_keys($labels))->delete();
            $this->index->update([$entry->id => $labels]);
        }
        OccupationIndex::invalidate();
    }

    public function deleted(ReferenceEntry $entry): void
    {
        if (in_array($entry->kind, OccupationIndex::INDEXED, true)) {
            OccupationIndex::invalidate();
        }
    }
}
