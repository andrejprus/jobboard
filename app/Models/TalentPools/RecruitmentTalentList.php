<?php

namespace App\Models\TalentPools;

use App\Models\Companies\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class RecruitmentTalentList extends Model
{
    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<RecruitmentTalentEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(RecruitmentTalentEntry::class, 'list_id');
    }
}
