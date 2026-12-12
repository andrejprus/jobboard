<?php

namespace App\Filters\Candidates;

use App\Models\JobCategories\ReferenceEntry;
use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;

final class AdminReferenceFilter
{
    /** @param Builder<User> $candidates */
    public static function apply(Builder $candidates, int $id): void
    {
        $entry = ReferenceEntry::query()->findOrFail($id, ['id', 'kind', 'code']);
        if ($entry->kind === 'skills') {
            $candidates->whereHas('skills.referenceEntry', static fn (Builder $skill) => $skill->whereKey($id));

            return;
        }

        if ($entry->kind === 'industries') {
            $candidates->whereHas('careerProfile', static fn (Builder $profile) =>
                $profile->whereJsonContains('data->job_preferences->preferred_industries', $id));

            return;
        }

        if ($entry->kind === 'certifications') {
            $candidates->whereHas('careerEntries', static fn (Builder $certificate) => $certificate
                ->where('type', ProfileEntryType::Certificate)->where('data->certification_id', $entry->id));

            return;
        }

        $related = match ($entry->kind) {
            'categories' => ReferenceEntry::query()->inOccupationTree($entry->id),
            'subcategories' => ReferenceEntry::query()->inOccupationBranch($entry->id),
            default => null,
        };
        $candidates->where(static fn (Builder $used) => $used
            ->whereHas('careerProfile.occupationReferences', static function (Builder $choices) use ($entry, $related): void {
                $choices->whereKey($entry->id);
                if ($related !== null) {
                    $choices->orWhereIn($choices->getModel()->getQualifiedKeyName(), (clone $related)->select('id'));
                }
            })
            ->orWhereHas('careerEntries', static function (Builder $history) use ($entry, $related): void {
                $history->where('type', ProfileEntryType::Work)->where(static function (Builder $record) use ($entry, $related): void {
                    $record->where('data->specialization_id', $entry->id);
                    $field = match ($entry->kind) {
                        'categories' => 'category_key',
                        'subcategories' => 'subcategory_code',
                        'professions' => 'profession_code',
                        default => null,
                    };
                    if ($field !== null) {
                        $record->orWhere('data->'.$field, $entry->code);
                    }
                    if ($related !== null) {
                        $record->orWhereIn('data->profession_code', (clone $related)->where('kind', 'professions')->select('code'));
                    }
                });
            }));
    }
}
