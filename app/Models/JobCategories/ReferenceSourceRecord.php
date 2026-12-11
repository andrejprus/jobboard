<?php

namespace App\Models\JobCategories;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ReferenceSourceRecord extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class);
    }
}
