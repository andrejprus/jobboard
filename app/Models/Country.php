<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Country extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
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
