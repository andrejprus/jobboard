<?php

namespace App\Models\Users;

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\UserRole;
use App\Enums\Users\AccountStatus;
use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Notifications\ResumeAlert;
use App\Models\Settings\UserSetting;
use App\Models\Skills\Skill;
use App\Notifications\Identity\ResetPasswordMail;
use App\Notifications\Identity\VerifyEmailMail;
use Database\Factories\Users\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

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
        return $this->cabinetType()?->value ?? '';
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
     */
    public function scopeDiscoverableByEmployers(Builder $query): void
    {
        $query->candidates()->whereDoesntHave('settings', fn (Builder $settings) => $settings->where('data->profile_visibility', false));
    }

    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class);
    }

    public function careerProfile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function careerEntries(): HasMany
    {
        return $this->hasMany(ProfileEntry::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function company(): HasOne
    {
        return $this->hasOne(Company::class);
    }

    public function teamCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_members')->withPivot(['role', 'active', 'joined_at', 'department_id', 'position', 'permissions']);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'skill_user');
    }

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
