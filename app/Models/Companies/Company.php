<?php

namespace App\Models\Companies;

use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanyStatus;
use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobListing;
use App\Models\Media\Concerns\HasRecruitmentDocuments;
use App\Models\Moderation\Report;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Users\User;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property CompanyStatus $company_status
 * @property int $profile_revision
 * @property-read int $locations_count
 * @property-read int $active_recruiters_count
 * @property Carbon|null $verified_at
 */
class Company extends Model
{
    use HasFactory;
    use HasRecruitmentDocuments;

    /**
     * Verification is set by administrators only (forceFill), never through mass assignment.
     */
    protected $guarded = ['id', 'verified_at', 'verified_by', 'company_status', 'profile_revision'];

    /**
     * Who verified the company is not part of any public or employer response.
     */
    protected $hidden = ['verified_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'company_status' => CompanyStatus::class, 'profile_revision' => 'integer'];
    }

    /** @return HasOne<CompanyProfile, $this> */
    public function publicProfile(): HasOne
    {
        return $this->hasOne(CompanyProfile::class);
    }

    /** @return HasOne<self, $this> */
    public function directoryIdentity(): HasOne
    {
        return $this->hasOne(self::class, 'id', 'id');
    }

    /** @param Builder<self> $query */
    public function scopeVisibleInDirectory(Builder $query, bool $includeAuthenticated = false): void
    {
        $visibility = $includeAuthenticated
            ? [CompanyProfileVisibility::Public, CompanyProfileVisibility::AuthenticatedUsers]
            : [CompanyProfileVisibility::Public];

        $query->where('company_status', CompanyStatus::Active)
            ->whereHas('user', fn (Builder $owner) => $owner->accountAvailable())
            ->where(fn (Builder $company) => $company->doesntHave('publicProfile')
                ->orWhereHas('publicProfile', fn (Builder $profile) => $profile->whereIn('profile_visibility', $visibility)));
    }

    /** @return HasMany<CompanyOffice, $this> */
    public function offices(): HasMany
    {
        return $this->hasMany(CompanyOffice::class);
    }

    /** @return HasMany<CompanyCatalogSelection, $this> */
    public function catalogSelections(): HasMany
    {
        return $this->hasMany(CompanyCatalogSelection::class);
    }

    /** @return HasMany<CompanyContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CompanyContact::class);
    }

    /** @return HasMany<CompanySocialLink, $this> */
    public function socialLinks(): HasMany
    {
        return $this->hasMany(CompanySocialLink::class);
    }

    /** @return HasMany<JobFormDepartment, $this> */
    public function departments(): HasMany
    {
        return $this->hasMany(JobFormDepartment::class);
    }

    /** @return HasMany<CompanyHiringStage, $this> */
    public function hiringStages(): HasMany
    {
        return $this->hasMany(CompanyHiringStage::class);
    }

    /** @return HasMany<CompanyCertification, $this> */
    public function certifications(): HasMany
    {
        return $this->hasMany(CompanyCertification::class);
    }

    /** @return HasMany<CompanyDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(CompanyDocument::class);
    }

    /** @return HasMany<RecruitmentActivity, $this> */
    public function profileActivity(): HasMany
    {
        return $this->hasMany(RecruitmentActivity::class)->where('action', 'company.updated')->where('subject_type', 'company')
            ->orderByDesc('id');
    }

    /** @return HasOne<CompanyAdminReview, $this> */
    public function adminReview(): HasOne
    {
        return $this->hasOne(CompanyAdminReview::class);
    }

    /** @return HasMany<JobListing, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    /** @return HasMany<JobListing, $this> */
    public function activeJobs(): HasMany
    {
        return $this->jobs()->available();
    }

    /** @return HasManyThrough<Application, JobListing, $this> */
    public function hires(): HasManyThrough
    {
        return $this->applications()->hiredOrPreviouslyHired();
    }

    /** @return HasMany<CompanyMember, $this> */
    public function activeRecruiters(): HasMany
    {
        return $this->members()->activeRecruiters();
    }

    /** @return HasManyThrough<Application, JobListing, $this> */
    public function applications(): HasManyThrough
    {
        return $this->hasManyThrough(Application::class, JobListing::class, 'company_id', 'job_id');
    }

    /** @return HasMany<RecruitmentInterview, $this> */
    public function interviews(): HasMany
    {
        return $this->hasMany(RecruitmentInterview::class);
    }

    /** @return MorphMany<Report, $this> */
    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CompanyMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function teamUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_members')->withPivot(['role', 'active', 'joined_at', 'department_id', 'position', 'permissions']);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return HasMany<CompanyVerificationDocument, $this> */
    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(CompanyVerificationDocument::class);
    }
}
