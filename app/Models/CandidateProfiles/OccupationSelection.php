<?php

namespace App\Models\CandidateProfiles;

use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Materialized selection. A narrower occupation may also be a separate career choice. */
final class OccupationSelection extends Pivot
{
    protected $table = 'candidate_occupation_references';

    public $timestamps = false;

    /** @return BelongsTo<Profile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function specializationParent(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'specialization_parent_id');
    }
}
