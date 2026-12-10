<?php

namespace App\Models\Geography;

use Database\Factories\Geography\CountryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property string $name
 * @property string|null $native_name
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

    public function regions(): HasMany
    {
        return $this->hasMany(Region::class);
    }

    public function cities(): HasManyThrough
    {
        return $this->hasManyThrough(City::class, Region::class);
    }

    public function directCities(): HasMany
    {
        return $this->hasMany(City::class)->whereNull('region_id');
    }
}
