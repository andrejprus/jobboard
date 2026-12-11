<?php

namespace App\Models\Companies;

use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CompanySocialLink extends Model
{
    public const array FIELDS = [
        'platform_id', 'url', 'label', 'is_public', 'sort_order',
    ];

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function platform(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class);
    }
}
