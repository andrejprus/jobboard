<?php

namespace App\Models\Candidates;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class RecruitmentCandidateList extends Model
{
    protected $fillable = ['company_id', 'user_id', 'name'];

    /** @return HasMany<RecruitmentCandidateListMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(RecruitmentCandidateListMember::class, 'list_id');
    }
}
