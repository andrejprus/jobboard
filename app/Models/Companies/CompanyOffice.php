<?php

namespace App\Models\Companies;

use App\Enums\Companies\CompanyLocationType;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use Database\Factories\Companies\CompanyOfficeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $country_id
 * @property int|null $region_id
 * @property int|null $city_id
 * @property string|null $street
 * @property string|null $building_number
 * @property string|null $office_number
 * @property string|null $postal_code
 * @property string|null $opening_hours
 * @property string|null $phone
 * @property string|null $email
 */
final class CompanyOffice extends Model
{
    /** @use HasFactory<CompanyOfficeFactory> */
    use HasFactory;

    public const array FIELDS = [
        'name', 'location_type', 'country_id', 'region_id', 'city_id', 'street',
        'building_number', 'office_number', 'postal_code', 'latitude', 'longitude', 'timezone',
        'phone', 'email', 'description', 'opening_hours', 'accessibility_description', 'facility_ids',
        'employees_count', 'is_headquarters', 'is_public', 'is_active',
    ];

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return [
            'location_type' => CompanyLocationType::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'employees_count' => 'integer',
            'facility_ids' => 'array',
            'is_headquarters' => 'boolean',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
