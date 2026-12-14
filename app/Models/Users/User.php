<?php

namespace App\Models\Users;

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\UserRole;
use App\Enums\Users\AccountStatus;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Audit\AuditLog;
use App\Models\Avatars\AvatarAsset;
use App\Models\CandidateProfiles\CandidateProfileReview;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Notifications\ResumeAlert;
use App\Models\Notifications\SavedSearchDelivery;
use App\Models\Resumes\Resume;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Settings\UserSetting;
use App\Models\Skills\Skill;
use App\Notifications\Identity\ResetPasswordMail;
use App\Notifications\Identity\VerifyEmailMail;
use Database\Factories\Users\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property AdminLevel|null $admin_level
 * @property UserRole|null $role
 * @property Carbon|null $terms_accepted_at
 * @property Carbon|null $last_login_at
 * @property list<string>|null $two_factor_recovery_codes
 * @property-read int $profile_views
 * @property-read int $resume_views
 * @property-read int $resume_downloads
 * @property-read int $companies_invited
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_step',
        'two_factor_confirmed_at',
        'two_factor_version',
        'is_admin',
        'admin_level',
        'blocked_at',
        'blocked_reason',
        'last_login_at',
        'terms_accepted_at',
        'marketing_opt_in',
        'account_deleted_at',
        'avatar_asset_id',
        'avatar_managed_at',
        'email_exact_match',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_last_step' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
            'admin_level' => AdminLevel::class,
            'blocked_at' => 'datetime',
            'last_login_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'account_deleted_at' => 'datetime',
            'avatar_managed_at' => 'datetime',
        ];
    }

    /**
     * The cabinet this account works in: `admin` for administrators (`is_admin`, which is never mass
     * assignable), otherwise `employer` or `candidate` (stored role `seeker`). Empty for an account
     * without a known role. Every authorization decision uses this, never `role` alone: the stored role
     * of an administrator is only a placeholder.
     */
    public function cabinet(): string
    {
        return $this->cabinetType()->value ?? '';
    }

    public function cabinetType(): ?Cabinet
    {
        return $this->isAdmin() ? Cabinet::Admin : $this->role?->cabinet();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify((new VerifyEmailMail)->locale($this->preferred_locale ?? app()->getLocale()));
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify((new ResetPasswordMail($token))->locale($this->preferred_locale ?? app()->getLocale()));
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function isEmployer(): bool
    {
        return $this->cabinetType() === Cabinet::Employer;
    }

    public function isSeeker(): bool
    {
        return $this->cabinetType() === Cabinet::Candidate;
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null || $this->account_deleted_at !== null;
    }

    public function canBeIndexed(): bool
    {
        return ! $this->isBlocked();
    }

    /** @param Builder<self> $query */
    public function scopeSearchIndexable(Builder $query): void
    {
        $query->accountAvailable();
    }

    /** @param Builder<self> $query */
    public function scopeAccountAvailable(Builder $query): void
    {
        $query->whereNull('blocked_at')->whereNull('account_deleted_at');
    }

    public function accountStatus(): AccountStatus
    {
        return $this->isBlocked() ? AccountStatus::Blocked : AccountStatus::Active;
    }

    public function twoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * Candidate accounts (stored role `seeker`), never administrators.
     */
    public function scopeCandidates(Builder $query): void
    {
        $query->where('role', UserRole::Seeker)->where('is_admin', false);
    }

    /**
     * Employer accounts, never administrators.
     */
    public function scopeEmployers(Builder $query): void
    {
        $query->where('role', UserRole::Employer)->where('is_admin', false);
    }

    /**
     * Candidates who allow employers to find them (setting `profile_visibility`, on unless switched off).
     *
     * @param  Builder<self>  $query
     */
    public function scopeDiscoverableByEmployers(Builder $query): void
    {
        $query->candidates()->whereDoesntHave('settings', fn (Builder $settings) => $settings->where('data->profile_visibility', false));
    }

    /** @return HasOne<UserSetting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class);
    }

    /** @return HasOne<CandidateProfileReview, $this> */
    public function candidateProfileReview(): HasOne
    {
        return $this->hasOne(CandidateProfileReview::class);
    }

    /** @return HasOne<Profile, $this> */
    public function careerProfile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /** @return BelongsTo<AvatarAsset, $this> */
    public function avatarAsset(): BelongsTo
    {
        return $this->belongsTo(AvatarAsset::class);
    }

    /** @return HasMany<ProfileEntry, $this> */
    public function careerEntries(): HasMany
    {
        return $this->hasMany(ProfileEntry::class);
    }

    /** @return HasMany<RecruitmentStageTransition, $this> */
    public function recruitmentStageTransitions(): HasMany
    {
        return $this->hasMany(RecruitmentStageTransition::class, 'actor_id');
    }

    /** @return HasMany<CandidateActivityEvent, $this> */
    public function candidateActivityEvents(): HasMany
    {
        return $this->hasMany(CandidateActivityEvent::class);
    }

    /** @return HasMany<Resume, $this> */
    public function resumes(): HasMany
    {
        return $this->hasMany(Resume::class);
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /** @return HasMany<Company, $this> */
    public function ownedCompanies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    /**
     * Default for clients that do not send a company identifier.
     *
     * @return HasOne<Company, $this>
     */
    public function company(): HasOne
    {
        return $this->hasOne(Company::class)->orderBy((new Company)->getQualifiedKeyName());
    }

    /** @return HasManyThrough<JobListing, Company, $this> */
    public function ownedJobs(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, Company::class);
    }

    /** @return BelongsTo<self, $this> */
    public function ownIdentity(): BelongsTo
    {
        return $this->belongsTo(self::class, $this->getKeyName());
    }

    /** @return MorphMany<Report, $this> */
    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    /** @return MorphMany<AuditLog, $this> */
    public function administrativeActions(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'subject');
    }

    public function teamCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_members')->withPivot(['role', 'active', 'joined_at', 'department_id', 'position', 'permissions']);
    }

    /** @return BelongsToMany<Skill, $this> */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'skill_user');
    }

    /** @return HasMany<SavedSearch, $this> */
    public function savedSearches(): HasMany
    {
        return $this->hasMany(SavedSearch::class);
    }

    /** @return HasMany<SavedSearchDelivery, $this> */
    public function searchDeliveries(): HasMany
    {
        return $this->hasMany(SavedSearchDelivery::class);
    }

    /** @return HasMany<ResumeAlert, $this> */
    public function resumeAlerts(): HasMany
    {
        return $this->hasMany(ResumeAlert::class);
    }

    public function employerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'employer_id');
    }

    public function seekerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'seeker_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }
}
