<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\Geography\Country;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Support\Settings\ReferenceSearchTerms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** @property int|null $country_id */
final class ReferenceEntry extends Model
{
    protected $fillable = ['default_icon_code'];

    protected function setLabelsAttribute(?string $value): void
    {
        $this->attributes['labels'] = $value;
        $this->attributes['search_terms'] = ReferenceSearchTerms::flatten(json_decode($value ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? []);
    }

    /** @param Builder<self> $query */
    public function scopeWithoutInactiveAncestors(Builder $query): void
    {
        $query->whereDoesntHave('parent', fn (Builder $ancestor) => $ancestor
            ->where('active', false)
            ->orWhereRelation('parent', 'active', false)
            ->orWhereRelation('parent.parent', 'active', false));
    }

    /** @param Builder<self> $query */
    public function scopeInOccupationBranch(Builder $query, int $parent): void
    {
        $query->where(fn (Builder $branch) => $branch->where('parent_id', $parent)
            ->orWhereIn($query->getModel()->getQualifiedKeyName(), OccupationReferenceLink::query()->enabled()
                ->where('reference_id', $parent)->where('kind', OccupationLinkKind::Category)->select('occupation_id')));
    }

    /** @param Builder<self> $query */
    public function scopeSpecializesOccupation(Builder $query, int $parent): void
    {
        $query->where(fn (Builder $entry) => $entry
            ->where(fn (Builder $local) => $local->where('kind', ReferenceKind::Positions)->where('parent_id', $parent))
            ->orWhere(fn (Builder $source) => $source->where('kind', ReferenceKind::Professions)
                ->whereIn('id', OccupationReferenceLink::query()->narrowerOccupations($parent))));
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<ReferenceSourceRecord, $this> */
    public function sourceRecords(): HasMany
    {
        return $this->hasMany(ReferenceSourceRecord::class, 'reference_id');
    }

    /** @return BelongsToMany<self, $this> */
    public function occupationReferences(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'occupation_reference_links', 'occupation_id', 'reference_id')
            ->withPivot('kind')->wherePivot('enabled', true);
    }

    /** @return HasManyThrough<JobListing, self, $this> */
    public function parentCategoryJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, self::class, 'id', 'category_id', 'parent_id', 'native_id');
    }

    /** @return HasManyThrough<JobListing, JobFormDetails, $this> */
    public function parentSubcategoryJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, JobFormDetails::class, 'data->subcategory_id', 'id', 'parent_id', 'job_id');
    }
}
