<?php

namespace App\Models\Candidates;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

final class RecruitmentCandidateListMember extends Pivot
{
    public $timestamps = false;

    protected $table = 'recruitment_candidate_list_members';

    /** @return BelongsTo<RecruitmentCandidateList, $this> */
    public function candidateList(): BelongsTo
    {
        return $this->belongsTo(RecruitmentCandidateList::class, 'list_id');
    }
}
