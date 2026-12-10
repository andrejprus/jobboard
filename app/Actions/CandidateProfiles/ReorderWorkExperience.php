<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Queries\CandidateProfiles\ProfileEntries;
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

            if ($changes !== []) {
                $case = implode(' ', array_map(
                    fn (int $id, int $position) => "WHEN {$id} THEN {$position}",
                    array_keys($changes), array_values($changes),
                ));
                $work->whereKey(array_keys($changes))->update(['sort_order' => DB::raw("CASE id {$case} END")]);
            }
        }, attempts: 3);
    }

    /** @param Builder<ProfileEntry> $work */
    private function materializeOrder(Builder $work): void
    {
        $ranks = (clone $work)->selectRaw('id, ROW_NUMBER() OVER (ORDER BY '.ProfileEntries::ORDER.') - 1 AS position');
        $rankQuery = $ranks->toSql();

        DB::update(<<<SQL
            WITH ranks AS ({$rankQuery})
            UPDATE candidate_profile_entries
            SET sort_order = (SELECT position FROM ranks WHERE ranks.id = candidate_profile_entries.id)
            WHERE id IN (SELECT id FROM ranks)
                AND sort_order IS NOT (SELECT position FROM ranks WHERE ranks.id = candidate_profile_entries.id)
            SQL, $ranks->getBindings());
    }
}
