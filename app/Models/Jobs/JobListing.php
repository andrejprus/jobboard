<?php

namespace App\Models\Jobs;

use App\Enums\Moderation\ModerationStatus;
use App\Filters\Jobs\JobKeywords;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Support\SalaryAmounts;
use Database\Factories\Jobs\JobListingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/** @property Carbon|null $expires_at */
class JobListing extends Model
{
    public const NEW_DAYS = 7;

    /** @use HasFactory<JobListingFactory> */
    use HasFactory;

    /**
     * Moderation fields are set by administrators only (forceFill), never through mass assignment.
     */
    protected $guarded = ['id', 'moderation_status', 'moderation_note', 'moderated_by', 'moderated_at', 'matching_salary_max_minor'];

    /**
     * The moderator and the internal note are not part of any public or employer response.
     */
    protected $hidden = ['moderation_note', 'moderated_by', 'moderated_at', 'matching_salary_max_minor'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'moderated_at' => 'datetime', 'published_at' => 'datetime', 'expires_at' => 'datetime',
            'closed_at' => 'datetime', 'archived_at' => 'datetime', 'paused_at' => 'datetime',
            'matching_salary_max_minor' => 'integer', 'matching_requirements' => 'array', 'screening_questions' => 'array', 'is_draft' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $model): void {
            if ($model->isDirty('matching_requirements')) {
                $model->setAttribute('matching_salary_max_minor', SalaryAmounts::matching($model->matching_requirements ?? []));
            }
        });
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'job_id');
    }

    public function jobFormDetails(): HasOne
    {
        return $this->hasOne(JobFormDetails::class, 'job_id');
    }

    public function scopeWithCardDetails(Builder $query): void
    {
        $query->with(['skills:id,name', 'jobFormDetails' => fn ($form) => $form->cardFields()]);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    /**
     * Jobs the public may see: not hidden by moderation.
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('job_listings.moderation_status', ModerationStatus::Approved->value);
    }

    public function scopePubliclyVisible(Builder $query): void
    {
        $query->approved()->where('job_listings.is_draft', false)->whereNull('job_listings.archived_at')->whereNull('job_listings.paused_at')
            ->where(fn (Builder $expiry) => $expiry->whereNull('job_listings.expires_at')->orWhere('job_listings.expires_at', '>', now()));
    }

    public function scopeAvailable(Builder $query): void
    {
        $query->publiclyVisible()->active();
    }

    public function scopeLifecycle(Builder $query, string $state): void
    {
        if ($state === 'active') {
            $query->available();

            return;
        }
        if ($state === 'archived') {
            $query->whereNotNull('job_listings.archived_at');

            return;
        }

        $query->whereNull('job_listings.archived_at')->where('job_listings.is_draft', $state === 'draft');
        match ($state) {
            'paused' => $query->whereNotNull('job_listings.paused_at'),
            'closed' => $query->whereNull('job_listings.paused_at')->where('job_listings.status', 'closed'),
            'expired' => $query->whereNull('job_listings.paused_at')->where('job_listings.status', 'active')->where('job_listings.expires_at', '<=', now()),
            default => null,
        };
    }

    public function lifecycleStatus(): string
    {
        return match (true) {
            $this->archived_at !== null => 'archived',
            $this->is_draft => 'draft',
            $this->paused_at !== null => 'paused',
            $this->status === 'closed' => 'closed',
            $this->expires_at?->lessThanOrEqualTo(now()) === true => 'expired',
            default => 'active',
        };
    }

    public function screeningKey(): string
    {
        return hash('sha256', json_encode($this->screening_questions ?? [], JSON_THROW_ON_ERROR));
    }

    public function isPubliclyVisible(): bool
    {
        return $this->moderation_status === ModerationStatus::Approved->value
            && ! $this->is_draft && $this->archived_at === null && $this->paused_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isAvailable(): bool
    {
        return $this->status === 'active' && $this->isPubliclyVisible();
    }

    public function acceptsApplications(?string $deadline): bool
    {
        return $this->isAvailable() && ($deadline === null || $deadline >= today()->toDateString());
    }

    /** Approved public jobs plus jobs the legacy owner may preview. */
    public function scopeVisibleTo(Builder $query, ?User $viewer): void
    {
        $companyId = $viewer?->isEmployer() && ! $viewer->isBlocked() ? $viewer->company?->getKey() : null;

        $query->where(fn (Builder $q) => $q
            ->publiclyVisible()
            ->when($companyId !== null, fn (Builder $own) => $own->orWhere('job_listings.company_id', $companyId)));
    }

    public function scopeFilter(Builder $query, array $filters, bool $publicIndex = false): void
    {
        if ($filters['category_id'] ?? false) {
            $query->where('category_id', $filters['category_id']);
        }

        if ($filters['type'] ?? false) {
            $query->where('job_type_id', $filters['type']);
        }

        if ($filters['search'] ?? false) {
            JobKeywords::apply($query, (string) $filters['search'], $publicIndex);
        }
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'job_skill', 'job_listing_id');
    }

    /**
     * Whether the user is the employer whose company posted this job.
     */
    public function isOwnedBy(?User $user): bool
    {
        $companyId = $user?->company?->getKey();

        return $companyId !== null && (int) $this->company_id === (int) $companyId;
    }
}
