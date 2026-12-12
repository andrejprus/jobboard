<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property OccupationLinkKind $kind */
final class OccupationReferenceLink extends Model
{
    /** @param Builder<self> $query */
    public function scopeNarrowerOccupations(Builder $query, int $parent): void
    {
        $query->enabled()->where('kind', OccupationLinkKind::Broader)->where('reference_id', $parent)->select('occupation_id');
    }

    public $timestamps = false;

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function occupation(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'occupation_id');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'reference_id');
    }

    /** @param Builder<self> $query */
    public function scopeEnabled(Builder $query): void
    {
        $query->where('enabled', true);
    }

    /** @param Builder<self> $query */
    public function scopeRelatedProfessions(Builder $query): void
    {
        $query->enabled()->whereIn('kind', [OccupationLinkKind::Related, OccupationLinkKind::Broader]);
    }

    protected function casts(): array
    {
        return ['kind' => OccupationLinkKind::class, 'enabled' => 'boolean'];
    }
}
