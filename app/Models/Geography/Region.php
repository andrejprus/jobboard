<?php

namespace App\Models\Geography;

use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use Database\Factories\Geography\RegionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property string $name
 * @property array<string, string>|null $labels
 * @property string|null $native_name
 * @property string|null $external_id
 * @property string|null $source
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort_order
 */
class Region extends Model
{
    /** @use HasFactory<RegionFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
            'description_labels' => 'array',
            'alternate_names' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return HasMany<City, $this> */
    public function cities(): HasMany
    {
        return $this->hasMany(City::class);
    }

    /** @return HasManyThrough<JobListing, JobFormDetails, $this> */
    public function discoveryJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, JobFormDetails::class, 'data->location->region_id', 'id', 'id', 'job_id');
    }

    /** @return HasMany<PartnerVacancy, $this> */
    public function partnerVacancies(): HasMany
    {
        return $this->hasMany(PartnerVacancy::class, 'region_id');
    }
}
