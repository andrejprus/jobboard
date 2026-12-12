<?php

namespace App\Models\JobCategories;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OccupationBranch extends Model
{
    protected $primaryKey = 'subcategory_id';

    public $incrementing = false;

    public $timestamps = false;

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'category_id');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'subcategory_id');
    }
}
