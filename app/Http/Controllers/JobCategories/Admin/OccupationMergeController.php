<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\MergeDuplicateProfession;
use App\Http\Requests\JobCategories\OccupationMergeRequest;
use App\Http\Resources\JobCategories\Admin\OccupationMergeResource;
use App\Queries\JobCategories\OccupationMerges;

final readonly class OccupationMergeController
{
    public function preview(OccupationMerges $merges, int $entry): OccupationMergeResource
    {
        return new OccupationMergeResource($merges->preview($entry));
    }

    public function apply(OccupationMergeRequest $request, MergeDuplicateProfession $merge, int $entry): OccupationMergeResource
    {
        $record = $merge->execute($entry, $request->safe()->integer('target_id'), $request->validated('revision'));

        return new OccupationMergeResource(['canonical_id' => $record->canonical_id, 'revision' => $record->revision, 'targets' => null]);
    }
}
