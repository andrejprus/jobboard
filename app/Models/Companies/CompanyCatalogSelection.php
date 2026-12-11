<?php

namespace App\Models\Companies;

use App\Models\JobCategories\ReferenceEntry;
use Database\Factories\Companies\CompanyCatalogSelectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string, mixed>|null $details */
final class CompanyCatalogSelection extends Model
{
    /** @use HasFactory<CompanyCatalogSelectionFactory> */
    use HasFactory;

    public const array FIELDS = [
        'reference_id', 'kind', 'is_public', 'details',
    ];

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'details' => 'array',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class);
    }
}
