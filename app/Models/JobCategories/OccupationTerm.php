<?php

namespace App\Models\JobCategories;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OccupationTerm extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'reference_id');
    }
}
