<?php

namespace App\Models\Geography;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property string $name */
class City extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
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

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
