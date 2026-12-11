<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobType extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** @return HasMany<JobListing, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    /** @return HasOne<ReferenceEntry, $this> */
    public function referenceEntry(): HasOne
    {
        return $this->hasOne(ReferenceEntry::class, 'native_id')->where('kind', ReferenceKind::EmploymentTypes);
    }

    /** @param Builder<self> $query */
    public function scopeVisibleForDiscovery(Builder $query): void
    {
        $query->whereDoesntHave('referenceEntry', fn (Builder $entry) => $entry->where('active', false));
    }
}
