<?php

namespace App\Models\Companies;

use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Company extends Model
{
    use HasFactory;

    /**
     * Verification is set by administrators only (forceFill), never through mass assignment.
     */
    protected $guarded = ['id', 'verified_at', 'verified_by'];

    /**
     * Who verified the company is not part of any public or employer response.
     */
    protected $hidden = ['verified_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    /** @return HasOne<CompanyProfile, $this> */
    public function publicProfile(): HasOne
    {
        return $this->hasOne(CompanyProfile::class);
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
