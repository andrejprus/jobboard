<?php

namespace App\Models\Skills;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Skill extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    /** @return HasMany<SkillSynonym, $this> */
    public function synonyms(): HasMany
    {
        return $this->hasMany(SkillSynonym::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'skill_user');
    }

    /** @return HasOne<ReferenceEntry, $this> */
    public function referenceEntry(): HasOne
    {
        return $this->hasOne(ReferenceEntry::class, 'native_id')->where('kind', ReferenceKind::Skills);
    }

    /** @param Builder<self> $query */
    public function scopeVisibleForDiscovery(Builder $query): void
    {
        $query->whereDoesntHave('referenceEntry', fn (Builder $entry) => $entry->where('active', false));
    }

    /** @return BelongsToMany<JobListing, $this> */
    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(JobListing::class, 'job_skill', 'skill_id', 'job_listing_id');
    }
}
