<?php

namespace App\Models\Geography;

use Database\Factories\Geography\CityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $name
 * @property string|null $native_name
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

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
