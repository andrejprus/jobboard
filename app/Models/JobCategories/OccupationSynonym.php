<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\OccupationAliasKind;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property OccupationAliasKind $kind */
final class OccupationSynonym extends Model
{
    public $timestamps = false;

    protected $fillable = ['locale', 'name', 'kind', 'source', 'active'];

    protected static function booted(): void
    {
        static::saving(static function (self $alias): void {
            if ($alias->isDirty('name')) {
                $alias->normalized = OccupationIndex::normalize($alias->name);
            }
        });
        static::saved(static fn () => OccupationIndex::invalidate());
        static::deleted(static fn () => OccupationIndex::invalidate());
    }

    public function revision(): string
    {
        return hash('sha256', json_encode([
            $this->id, $this->reference_id, $this->name, $this->kind->value, $this->locale, $this->active, $this->source,
        ], JSON_THROW_ON_ERROR));
    }

    protected function casts(): array
    {
        return ['active' => 'boolean', 'kind' => OccupationAliasKind::class];
    }

    /** @param Builder<self> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->where('active', true);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'reference_id');
    }
}
