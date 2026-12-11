<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class OccupationReferenceLink extends Model
{
    /** @param Builder<self> $query */
    public function scopeNarrowerOccupations(Builder $query, int $parent): void
    {
        $query->enabled()->where('kind', OccupationLinkKind::Broader)->where('reference_id', $parent)->select('occupation_id');
    }

    public $timestamps = false;

    /** @param Builder<self> $query */
    public function scopeEnabled(Builder $query): void
    {
        $query->where('enabled', true);
    }

    protected function casts(): array
    {
        return ['kind' => OccupationLinkKind::class, 'enabled' => 'boolean'];
    }
}
