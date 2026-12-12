<?php

namespace App\Models\JobCategories;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OccupationMerge extends Model
{
    public const UPDATED_AT = null;

    protected $primaryKey = 'duplicate_id';

    public $incrementing = false;

    protected $fillable = ['canonical_id', 'revision'];

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function duplicate(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'duplicate_id');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function canonical(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'canonical_id');
    }
}
