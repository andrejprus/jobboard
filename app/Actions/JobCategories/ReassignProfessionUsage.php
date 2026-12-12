<?php

namespace App\Actions\JobCategories;

use App\Events\JobCategories\ProfessionConsolidating;

use App\Models\Notifications\ResumeAlert;
use App\Enums\SavedSearches\SavedSearchKind;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\SavedSearches\SavedSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final readonly class ReassignProfessionUsage
{
    /** Called only inside the reviewed catalog merge transaction. */
    public function execute(ReferenceEntry $source, ReferenceEntry $target): void
    {
        // Preserve the model observers for publication changes and the candidate's search index.
        JobFormDetails::query()->where('profession_id', $source->id)
            ->eachById(static function (JobFormDetails $form) use ($target): void {
                $form->update(['data' => [...$form->data, 'profession_id' => $target->id]]);
            }, 100);

        $old = $source->code;
        $new = $target->code;
        event(new ProfessionConsolidating($old, $new));
        ProfessionSuggestion::query()->where('profession_id', $source->id)->update(['profession_id' => $target->id]);

        ResumeAlert::withoutTimestamps(static fn () => ResumeAlert::query()
            ->where('search_criteria->profession_code', $old)->update(['search_criteria->profession_code' => $new]));

        SavedSearch::query()->where('search_kind', SavedSearchKind::Jobs)
            ->where(static fn (Builder $filters) => $filters
                ->whereIn('filters->profession_id', [$source->id, (string) $source->id])
                ->orWhereJsonContains('filters->profession_ids', $source->id)
                ->orWhereJsonContains('filters->profession_ids', (string) $source->id))
            ->chunkById(100, static function (Collection $searches) use ($source, $target): void {
                $rows = $searches->map(static function (SavedSearch $search) use ($source, $target): array {
                    $filters = $search->filters;
                    if ((int) ($filters['profession_id'] ?? 0) === $source->id) {
                        $filters['profession_id'] = $target->id;
                    }
                    if (isset($filters['profession_ids'])) {
                        $filters['profession_ids'] = self::replace($filters['profession_ids'], $source->id, $target->id);
                    }
                    $search->filters = $filters;

                    return $search->getAttributes();
                });
                // A catalog redirect doesn't reset the saved-search notification cursor.
                SavedSearch::withoutTimestamps(static fn () => SavedSearch::query()->upsert($rows->all(), ['id'], ['filters']));
            });
    }

    private static function replace(array $list, int|string $old, int|string $new): array
    {
        return array_values(array_unique(array_map(static fn ($value) => (string) $value === (string) $old ? $new : $value, $list)));
    }
}
