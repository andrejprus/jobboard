<?php

namespace App\Models\Geography;

use App\Models\Jobs\PartnerVacancy;
use App\Models\Media\MediaAttachment;
use Database\Factories\Geography\CityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * @property string|null $search_name
 * @property string $name
 * @property string|null $native_name
 * @property string|null $external_id
 * @property string|null $source
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort_order
 */
class City extends Model
{
    /** @use HasFactory<CityFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
            'description_labels' => 'array',
            'alternate_names' => 'array',
            'population' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_capital' => 'boolean',
            'is_regional_capital' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return DiscoveryJobs<$this> */
    public function discoveryJobs(): DiscoveryJobs
    {
        return new DiscoveryJobs($this);
    }

    /** @return DiscoveryJobs<$this> */
    public function regionalDiscoveryJobs(): DiscoveryJobs
    {
        return new DiscoveryJobs($this, regional: true);
    }

    /** @return HasMany<self, $this> */
    public function sameSearchName(): HasMany
    {
        return $this->hasMany(self::class, 'search_name', 'search_name');
    }

    /** @param Builder<self> $query */
    public function scopeWithoutDiscoveryNamesakes(Builder $query): void
    {
        $query->whereDoesntHave('sameSearchName', fn (Builder $names) => $names
            ->whereColumn($names->getModel()->qualifyColumn('country_id'), $this->qualifyColumn('country_id'))
            ->whereColumn($names->getModel()->getQualifiedKeyName(), '<>', $this->getQualifiedKeyName()));
    }

    /** @return MorphOne<MediaAttachment, $this> */
    public function coverImage(): MorphOne
    {
        return $this->morphOne(MediaAttachment::class, 'attachable')->where('slot', MediaAttachment::COVER);
    }

    /** @return HasMany<PartnerVacancy, $this> */
    public function partnerVacancies(): HasMany
    {
        return $this->hasMany(PartnerVacancy::class, 'city_id');
    }
}
