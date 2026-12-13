<?php

namespace App\Models\Geography;

use App\Models\Jobs\PartnerVacancy;
use Database\Factories\Geography\CountryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property string $name
 * @property string|null $native_name
 * @property string|null $external_id
 * @property string|null $source
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort_order
 */
class Country extends Model
{
    /** @use HasFactory<CountryFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
            'description_labels' => 'array',
            'alternate_names' => 'array',
            'is_active' => 'boolean',
            'allows_direct_cities' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<Region, $this> */
    public function regions(): HasMany
    {
        return $this->hasMany(Region::class);
    }

    /** @return HasManyThrough<City, Region, $this> */
    public function cities(): HasManyThrough
    {
        return $this->hasManyThrough(City::class, Region::class);
    }

    /** @return HasMany<City, $this> */
    public function directCities(): HasMany
    {
        return $this->hasMany(City::class)->whereNull('region_id');
    }

    /** @return DiscoveryJobs<$this> */
    public function discoveryJobs(): DiscoveryJobs
    {
        return new DiscoveryJobs($this);
    }

    /** @return HasMany<PartnerVacancy, $this> */
    public function partnerVacancies(): HasMany
    {
        return $this->hasMany(PartnerVacancy::class, 'country_id');
    }
}
