<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Geography\Country;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Observers\JobCategories\OccupationObserver;
use App\Services\JobCategories\LpkDataset;
use App\Support\Settings\ReferenceSearchTerms;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int|null $country_id
 * @property array<string, string>|null $description_revisions
 */
#[ObservedBy(OccupationObserver::class)]
final class ReferenceEntry extends Model
{
    protected $fillable = ['default_icon_code'];

    protected function casts(): array
    {
        return ['description_revisions' => 'array'];
    }

    /** Local summaries are distinct from the original classification text. */
    public function descriptionOrigin(string $locale): ?string
    {
        $revision = $this->description_revisions[$locale] ?? null;
        if ($revision === null) {
            return null;
        }
        $value = json_decode($this->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR)[$locale] ?? null;
        if (blank($value)) {
            return null;
        }

        return $revision === hash('xxh3', $value) ? 'editorial' : 'editor';
    }

    /** @return HasOne<OccupationMerge, $this> */
    public function merge(): HasOne
    {
        return $this->hasOne(OccupationMerge::class, 'duplicate_id');
    }

    /** @return HasMany<OccupationMerge, $this> */
    public function mergedDuplicates(): HasMany
    {
        return $this->hasMany(OccupationMerge::class, 'canonical_id');
    }

    protected function setLabelsAttribute(?string $value): void
    {
        $this->attributes['labels'] = $value;
        $this->attributes['search_terms'] = ReferenceSearchTerms::flatten(json_decode($value ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? []);
    }

    /** @param Builder<self> $query */
    public function scopeWithoutInactiveAncestors(Builder $query): void
    {
        // Occupation paths are bounded to category / subcategory / profession / position.
        // Uncorrelated sets avoid rechecking the same parent for every row and search term.
        $disabled = self::query()->where('active', false)->select('id');
        $parents = (clone $disabled)->orWhereIn('parent_id', $disabled);
        $ancestors = (clone $disabled)->orWhereIn('parent_id', $parents);
        $query->where(static fn (Builder $visible) => $visible->whereNull('parent_id')
            ->orWhereNotIn('parent_id', $ancestors));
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

    /** @return HasMany<OccupationReferenceLink, $this> */
    public function broaderLinks(): HasMany
    {
        return $this->outgoingLinks()->where('kind', OccupationLinkKind::Broader)->where('enabled', true);
    }

    /** Only uses the visible parent and links loaded by the query. */
    public function specializes(?self $profession): bool
    {
        if ($profession?->kind !== ReferenceKind::Professions->value || ! $profession->active || ! $this->active) {
            return false;
        }
        if ($this->kind === ReferenceKind::Positions->value) {
            return $this->parent_id === $profession->id;
        }

        return $this->kind === ReferenceKind::Professions->value && $this->relationLoaded('broaderLinks')
            && $this->getRelation('broaderLinks')->contains('reference_id', $profession->id);
    }

    /** @param Builder<self> $query */
    public function scopeSpecializesColumn(Builder $query, string $parent): void
    {
        $query->whereIn($parent, self::query()->where('kind', ReferenceKind::Professions)->where('active', true)
            ->withoutInactiveAncestors()->select('id'))
            ->where(static fn (Builder $entry) => $entry
                ->where(static fn (Builder $position) => $position->where('kind', ReferenceKind::Positions)->whereColumn('parent_id', $parent))
                ->orWhere(static fn (Builder $narrower) => $narrower->where('kind', ReferenceKind::Professions)
                    ->whereHas('broaderLinks', static fn (Builder $links) => $links->whereColumn('reference_id', $parent))));
    }

    /** @param Builder<self> $query */
    public function scopeFromLpk(Builder $query): void
    {
        $query->whereRelation('sourceRecords', 'source', LpkDataset::SOURCE);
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

    /** @return HasMany<OccupationTerm, $this> */
    public function occupationTerms(): HasMany
    {
        return $this->hasMany(OccupationTerm::class, 'reference_id');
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

    /** @return BelongsToMany<self, $this> */
    public function linkedOccupations(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'occupation_reference_links', 'reference_id', 'occupation_id')
            ->withPivot('kind')->wherePivot('enabled', true);
    }

    /** @return HasMany<OccupationReferenceLink, $this> */
    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(OccupationReferenceLink::class, 'occupation_id');
    }

    /** @return HasMany<OccupationReferenceLink, $this> */
    public function incomingLinks(): HasMany
    {
        return $this->hasMany(OccupationReferenceLink::class, 'reference_id');
    }

    /** @return HasMany<OccupationSynonym, $this> */
    public function synonyms(): HasMany
    {
        return $this->hasMany(OccupationSynonym::class, 'reference_id');
    }

    /** @return HasManyThrough<Company, CompanyProfile, $this> */
    public function industryCompanies(): HasManyThrough
    {
        return $this->hasManyThrough(Company::class, CompanyProfile::class, 'industry_id', 'id', 'id', 'company_id');
    }

    /** @return HasMany<self, $this> */
    public function professions(): HasMany
    {
        return $this->children()->where('kind', ReferenceKind::Professions);
    }

    /** @return HasMany<self, $this> */
    public function specializations(): HasMany
    {
        return $this->children()->where('kind', ReferenceKind::Positions);
    }

    /** @return BelongsToMany<self, $this> */
    public function narrowerProfessions(): BelongsToMany
    {
        return $this->linkedOccupations()->wherePivot('kind', OccupationLinkKind::Broader->value)
            ->where($this->qualifyColumn('kind'), ReferenceKind::Professions);
    }

    /** @return BelongsToMany<self, $this> */
    public function recommendedSkills(): BelongsToMany
    {
        return $this->occupationReferences()->wherePivotIn('kind', [
            OccupationLinkKind::EssentialSkill->value, OccupationLinkKind::OptionalSkill->value,
        ]);
    }

    /** @return BelongsToMany<self, $this> */
    public function skillProfessions(): BelongsToMany
    {
        return $this->linkedOccupations()->wherePivotIn('kind', [
            OccupationLinkKind::EssentialSkill->value, OccupationLinkKind::OptionalSkill->value,
        ]);
    }

    /** @return BelongsToMany<self, $this> */
    public function certifications(): BelongsToMany
    {
        return $this->occupationReferences()->wherePivot('kind', OccupationLinkKind::Certification->value);
    }

    /** @return BelongsToMany<self, $this> */
    public function industries(): BelongsToMany
    {
        return $this->occupationReferences()->wherePivot('kind', OccupationLinkKind::Industry->value);
    }

    /** @return BelongsToMany<self, $this> */
    public function additionalProfessions(): BelongsToMany
    {
        return $this->linkedOccupations()->wherePivot('kind', OccupationLinkKind::Category->value);
    }

    /** @return CategoryListings<$this> */
    public function categoryJobs(): CategoryListings
    {
        return new CategoryListings($this, 'native_id');
    }

    /** @return HasManyThrough<JobListing, JobFormDetails, $this> */
    public function professionJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, JobFormDetails::class, 'profession_id', 'id', 'id', 'job_id');
    }

    /** @return HasManyThrough<JobListing, JobFormDetails, $this> */
    public function specializationJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, JobFormDetails::class, 'specialization_id', 'id', 'id', 'job_id');
    }

    /** @return HasManyThrough<JobListing, JobFormDetails, $this> */
    public function subcategoryJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, JobFormDetails::class, 'subcategory_id', 'id', 'id', 'job_id');
    }

    /** @return BelongsToMany<self, $this> */
    public function secondaryBranches(): BelongsToMany
    {
        return $this->occupationReferences()->wherePivot('kind', OccupationLinkKind::Category->value);
    }

    /** @param Builder<self> $query */
    public function scopeInOccupationTree(Builder $query, int $parent): void
    {
        $branches = self::query()->where('kind', ReferenceKind::Subcategories)
            ->where('parent_id', $parent)->where('active', true)->withoutInactiveAncestors()->select('id');
        $query->where(static fn (Builder $choices) => $choices->inOccupationBranch($parent)
            ->orWhereIn('parent_id', $branches)
            ->orWhereIn($choices->getModel()->getQualifiedKeyName(), OccupationReferenceLink::query()->enabled()
                ->where('kind', OccupationLinkKind::Category)->whereIn('reference_id', $branches)->select('occupation_id')));
    }

    /** @return HasManyThrough<JobListing, self, $this> */
    public function parentCategoryJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, self::class, 'id', 'category_id', 'parent_id', 'native_id');
    }

    /** @return HasManyThrough<JobListing, JobFormDetails, $this> */
    public function parentSubcategoryJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, JobFormDetails::class, 'subcategory_id', 'id', 'parent_id', 'job_id');
    }

    /** @return HasMany<PartnerVacancy, $this> */
    public function partnerProfessions(): HasMany
    {
        return $this->hasMany(PartnerVacancy::class, 'profession_id');
    }

    /** @return HasMany<PartnerVacancy, $this> */
    public function partnerBranches(): HasMany
    {
        return $this->hasMany(PartnerVacancy::class, 'subcategory_id');
    }

    /** @return HasMany<UztVacancy, $this> */
    public function uztVacancies(): HasMany
    {
        return $this->hasMany(UztVacancy::class, 'profession_id');
    }
}
