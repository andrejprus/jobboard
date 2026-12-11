<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\Jobs\JobListing;
use App\Models\Media\MediaAttachment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Category extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** @return HasMany<JobListing, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    /** @return HasManyThrough<JobListing, self, $this> */
    public function jobsInSameNamedCategories(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, self::class, 'name', 'category_id', 'name', 'id');
    }

    /** @return HasOne<ReferenceEntry, $this> */
    public function referenceEntry(): HasOne
    {
        return $this->hasOne(ReferenceEntry::class, 'native_id')->where('kind', ReferenceKind::Categories);
    }

    /** @param Builder<self> $query */
    public function scopeVisibleForDiscovery(Builder $query): void
    {
        $query->whereDoesntHave('referenceEntry', fn (Builder $entry) => $entry->where('active', false));
    }

    /** @return MorphOne<MediaAttachment, $this> */
    public function coverImage(): MorphOne
    {
        return $this->morphOne(MediaAttachment::class, 'attachable')->where('slot', MediaAttachment::COVER);
    }
}
