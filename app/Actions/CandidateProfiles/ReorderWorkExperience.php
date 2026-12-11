<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ReorderWorkExperience
{
    /** @param list<int|string> $ids */
    public function __invoke(int $userId, array $ids): void
    {
        $ids = array_map(intval(...), $ids);

        DB::transaction(function () use ($userId, $ids) {
            $work = ProfileEntry::query()->where(['user_id' => $userId, 'type' => 'work']);
            $selected = (clone $work)->whereKey($ids);
            $positions = $selected->pluck('sort_order', 'id');
            abort_if($positions->count() !== count($ids), 404);

            if ($positions->containsStrict(null) || $positions->duplicatesStrict()->isNotEmpty()) {
                $this->materializeOrder($work);
                $positions = $selected->pluck('sort_order', 'id');
            }

            $slots = $positions->sort()->values();
            $changes = [];
            foreach ($ids as $index => $id) {
                if ((int) $positions->get($id) !== (int) $slots->get($index)) {
                    $changes[$id] = (int) $slots->get($index);
                }
            }

            $this->storePositions($work, $changes);
        }, attempts: 3);
    }

    /** @param Builder<ProfileEntry> $work */
    private function materializeOrder(Builder $work): void
    {
        $changes = [];
        foreach ((clone $work)->select(['id', 'sort_order'])->inTimelineOrder()->cursor() as $position => $entry) {
            if ($entry->sort_order === null || (int) $entry->sort_order !== $position) {
                $changes[$entry->id] = $position;
            }
        }

        ProfileEntry::withoutTimestamps(fn () => $this->storePositions($work, $changes));
    }

    /**
     * @param  Builder<ProfileEntry>  $work
     * @param  array<int, int>  $positions
     */
    private function storePositions(Builder $work, array $positions): void
    {
        foreach (array_chunk($positions, 100, preserve_keys: true) as $batch) {
            $rows = (clone $work)->whereKey(array_keys($batch))->get(['id', 'user_id', 'type', 'data'])
                ->map(static fn (ProfileEntry $entry): array => [
                    ...$entry->getRawOriginal(), 'sort_order' => $batch[$entry->id],
                ])->all();

            $work->upsert($rows, ['id'], ['sort_order']);
        }
    }
}
