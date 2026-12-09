<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Queries\CandidateProfiles\ProfileEntries;
use Illuminate\Support\Facades\DB;

final class ReorderWorkExperience
{
    public function __construct(private readonly ProfileEntries $entries) {}

    public function __invoke(int $userId, array $ids): void
    {
        $ids = array_map(intval(...), $ids);

        DB::transaction(function () use ($userId, $ids) {
            $all = $this->entries->workIds($userId);
            abort_if(array_diff($ids, $all) !== [], 404);

            $positions = array_flip($ids);
            $ordered = $all;
            // The replacement order consumes the caller's ids sequentially.
            $next = 0;
            foreach ($all as $index => $id) {
                if (isset($positions[$id])) {
                    $ordered[$index] = $ids[$next++];
                }
            }

            foreach (array_chunk($ordered, 100, true) as $chunk) {
                ProfileEntry::query()->where(['user_id' => $userId, 'type' => 'work'])->whereKey(array_values($chunk))
                    ->update(['sort_order' => DB::raw('CASE id '.implode(' ', array_map(
                        fn ($position) => 'WHEN '.(int) $chunk[$position].' THEN '.(int) $position,
                        array_keys($chunk),
                    )).' END')]);
            }
        }, attempts: 3);
    }
}
