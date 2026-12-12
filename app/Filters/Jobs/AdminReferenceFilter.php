<?php

namespace App\Filters\Jobs;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Builder;

final class AdminReferenceFilter
{
    /** @param Builder<JobListing> $jobs */
    public static function apply(Builder $jobs, int $id): void
    {
        $entry = ReferenceEntry::query()->findOrFail($id, ['id', 'kind', 'native_id']);
        match ($entry->kind) {
            'categories' => $entry->native_id ? $jobs->inJobCategory($entry->native_id) : $jobs->whereKey([]),
            'subcategories' => $jobs->whereRelation('jobFormDetails', 'subcategory_id', $entry->id),
            'professions' => $jobs->whereHas('jobFormDetails', static fn (Builder $form) => $form
                ->where('profession_id', $entry->id)->orWhere('specialization_id', $entry->id)),
            'positions' => $jobs->whereRelation('jobFormDetails', 'specialization_id', $entry->id),
            'skills' => $jobs->whereHas('skills.referenceEntry', static fn (Builder $skill) => $skill->whereKey($id)),
            'certifications' => $jobs->whereHas('jobFormDetails.certifications', static fn (Builder $certificates) => $certificates->whereKey($id)),
            default => $jobs->whereKey([]),
        };
    }
}
