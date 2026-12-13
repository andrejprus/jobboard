<?php

namespace App\Models\Jobs;

use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobStatus;
use App\Enums\Moderation\ModerationStatus;
use App\Filters\Jobs\JobKeywords;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Favorites\CandidateFavorite;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobCategoryLink;
use App\Models\JobCategories\JobType;
use App\Models\Media\Concerns\HasRecruitmentDocuments;
use App\Models\Media\MediaAttachment;
use App\Models\Moderation\Report;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Observers\Seo\JobIndexingObserver;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\SalaryAmounts;
use Carbon\Carbon;
use Database\Factories\Jobs\JobListingFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * @property Carbon|null $expires_at
 * @property Carbon|null $publication_order_at
 * @property Carbon|null $published_at
 * @property Carbon|null $closed_at
 * @property-read bool $is_favorite
 * @property-read int|null $matching_skills
 * @property JobPriority|null $priority
 * @property JobStatus|null $status
 * @property ModerationStatus|null $moderation_status
 * @property int|null $company_office_id
 * @property array<string, mixed>|null $matching_requirements
 */
#[ObservedBy(JobIndexingObserver::class)]
class JobListing extends Model
{
    use HasRecruitmentDocuments;

    public const NEW_DAYS = JobDateFilter::Week->value;

    /** @use HasFactory<JobListingFactory> */
    use HasFactory;

    /**
     * Moderation fields are set by administrators only (forceFill), never through mass assignment.
     */
    protected $guarded = ['id', 'moderation_status', 'moderation_note', 'moderated_by', 'moderated_at', 'matching_salary_max_minor', 'publication_order_at', 'title_sort_key'];

    /**
     * The moderator and the internal note are not part of any public or employer response.
     */
    protected $hidden = ['moderation_note', 'moderated_by', 'moderated_at', 'matching_salary_max_minor', 'publication_order_at', 'title_sort_key'];

    public function setTitleAttribute(string $title): void
    {
        $this->attributes['title'] = $title;
        $this->attributes['title_sort_key'] = strtolower($title);
    }

    /** @return BelongsTo<CompanyOffice, $this> */
    public function companyOffice(): BelongsTo
    {
        return $this->belongsTo(CompanyOffice::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => JobStatus::class, 'moderation_status' => ModerationStatus::class,
            'publication_order_at' => 'datetime', 'moderated_at' => 'datetime', 'published_at' => 'datetime', 'expires_at' => 'datetime',
            'closed_at' => 'datetime', 'archived_at' => 'datetime', 'paused_at' => 'datetime',
            'matching_salary_max_minor' => 'integer', 'matching_requirements' => 'array', 'screening_questions' => 'array', 'is_draft' => 'boolean',
            'company_office_id' => 'integer',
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

    public function updateTimestamps(): static
    {
        parent::updateTimestamps();
        if (! $this->exists || $this->isDirty(['published_at', 'created_at'])) {
            $this->publication_order_at = $this->published_at ?? $this->created_at;
        }

        return $this;
    }

    /** @param Builder<self> $query */
    public function scopeOrderByPublication(Builder $query, string $direction = 'desc'): void
    {
        $query->orderBy($this->qualifyColumn('publication_order_at'), $direction);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<JobType, $this> */
    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class);
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'job_id');
    }

    /** @return HasManyThrough<RecruitmentInterview, Application, $this> */
    public function interviews(): HasManyThrough
    {
        return $this->hasManyThrough(RecruitmentInterview::class, Application::class, 'job_id');
    }

    /** @return HasOne<self, $this> */
    public function ownListing(): HasOne
    {
        return $this->hasOne(self::class, 'id');
    }

    /** @return HasMany<CandidateFavorite, $this> */
    public function favorites(): HasMany
    {
        return $this->hasMany(CandidateFavorite::class, 'job_id');
    }

    /** @param Builder<self> $query */
    public function scopePublishedSince(Builder $query, DateTimeInterface $date): void
    {
        $published = $this->qualifyColumn('published_at');
        $created = $this->qualifyColumn('created_at');
        $query->where(fn (Builder $window) => $window->where($published, '>=', $date)
            ->orWhere(fn (Builder $legacy) => $legacy->whereNull($published)->where($created, '>=', $date)));
    }

    /** @return HasOne<JobFormDetails, $this> */
    public function jobFormDetails(): HasOne
    {
        return $this->hasOne(JobFormDetails::class, 'job_id');
    }

    /** @return MorphMany<Report, $this> */
    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    /** @return HasMany<self, $this> */
    public function jobsInSameCountry(): HasMany
    {
        return $this->hasMany(self::class, 'country', 'country');
    }

    /** @return HasMany<self, $this> */
    public function jobsInSameCity(): HasMany
    {
        return $this->hasMany(self::class, 'city', 'city');
    }

    /** @return HasOne<RecruitmentJobDetail, $this> */
    public function recruitmentDetail(): HasOne
    {
        $company = $this->qualifyColumn('company_id');

        return $this->hasOne(RecruitmentJobDetail::class, 'job_id')
            ->whereHas('job', fn (Builder $job) => $job->whereColumn($company, (new RecruitmentJobDetail)->qualifyColumn('company_id')));
    }

    /** @return BelongsToMany<CompanyMember, $this> */
    public function assignedMembers(): BelongsToMany
    {
        return $this->belongsToMany(CompanyMember::class, 'company_member_jobs', 'job_id', 'company_member_id');
    }

    /** @param Builder<self> $query */
    public function scopeWithCardDetails(Builder $query): void
    {
        $query->with(['category.referenceEntry:id,kind,native_id,labels,active', 'skills:id,name', 'jobFormDetails' => fn ($form) => $form->cardFields()]);
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), JobStatus::Active)->whereNull($this->qualifyColumn('closed_at'));
    }

    /**
     * Jobs the public may see: not hidden by moderation.
     *
     * @param  Builder<self>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where($this->qualifyColumn('moderation_status'), ModerationStatus::Approved);
    }

    /** @param Builder<self> $query */
    public function scopePubliclyVisible(Builder $query): void
    {
        $query->approved()->where($this->qualifyColumn('is_draft'), false)->whereNull($this->qualifyColumn('archived_at'))->whereNull($this->qualifyColumn('paused_at'))
            ->where(fn (Builder $expiry) => $expiry->whereNull($this->qualifyColumn('expires_at'))->orWhere($this->qualifyColumn('expires_at'), '>', now()));
    }

    /** @param Builder<self> $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->publiclyVisible()->active();
    }

    /** @param Builder<self> $query */
    public function scopeAvailableForDiscovery(Builder $query, bool $indexableOnly = false): void
    {
        $query->available()->withDiscoverableEmployer($indexableOnly);
        if ($indexableOnly) {
            $instant = now();
            $query->where(fn (Builder $publication) => $publication->whereNull($this->qualifyColumn('published_at'))
                ->orWhere($this->qualifyColumn('published_at'), '<=', $instant))
                ->whereDoesntHave('jobFormDetails', static fn (Builder $details) => $details
                    ->where('application_deadline_micros', '<=', ApplicationDeadline::microseconds($instant)));
        }
    }

    /**
     * @param  Builder<self>  $jobs
     * @return Builder<self>
     */
    public static function constrainDiscovery(Builder $jobs, bool $indexableOnly): Builder
    {
        return $jobs->availableForDiscovery($indexableOnly);
    }

    /** @param Builder<self> $query */
    public function scopeWithDiscoverableEmployer(Builder $query, bool $indexableOnly = false): void
    {
        $company = new Company;
        $employers = $company->newQuery()->visibleInDirectory()->whereHas('user', static fn (Builder $owner) => $indexableOnly
            ? $owner->searchIndexable() : $owner->accountAvailable())->select($company->getQualifiedKeyName());

        $query->whereIn($this->qualifyColumn('company_id'), $employers);
    }

    /** @param Builder<self> $query */
    public function scopeWithoutDemoEmployers(Builder $query): void
    {
        $query->whereRelation('company.user', 'is_demo', false);
    }

    /** @param Builder<self> $query */
    public function scopeWithIndexableEmployer(Builder $query): void
    {
        $query->withDiscoverableEmployer(indexableOnly: true);
    }

    /** @param Builder<self> $query */
    public function scopeLifecycle(Builder $query, JobLifecycle $state, bool $requireApproval = true): void
    {
        if ($state === JobLifecycle::Archived) {
            $query->whereNotNull($this->qualifyColumn('archived_at'));

            return;
        }

        $query->whereNull($this->qualifyColumn('archived_at'))->where($this->qualifyColumn('is_draft'), $state === JobLifecycle::Draft);
        match ($state) {
            JobLifecycle::Active => $query->active()->whereNull($this->qualifyColumn('paused_at'))
                ->where(fn (Builder $expiry) => $expiry->whereNull($this->qualifyColumn('expires_at'))->orWhere($this->qualifyColumn('expires_at'), '>', now()))
                ->when($requireApproval, fn (Builder $visible) => $visible->approved()),
            JobLifecycle::Paused => $query->whereNotNull($this->qualifyColumn('paused_at')),
            JobLifecycle::Closed => $query->whereNull($this->qualifyColumn('paused_at'))
                ->where(fn (Builder $closed) => $closed->where($this->qualifyColumn('status'), JobStatus::Closed)
                    ->orWhereNotNull($this->qualifyColumn('closed_at'))),
            JobLifecycle::Expired => $query->active()->whereNull($this->qualifyColumn('paused_at'))->where($this->qualifyColumn('expires_at'), '<=', now()),
            JobLifecycle::Draft => null,
        };
    }

    public function lifecycleStatus(): JobLifecycle
    {
        return match (true) {
            $this->archived_at !== null => JobLifecycle::Archived,
            $this->is_draft => JobLifecycle::Draft,
            $this->paused_at !== null => JobLifecycle::Paused,
            $this->isClosed() => JobLifecycle::Closed,
            $this->expires_at?->lessThanOrEqualTo(now()) === true => JobLifecycle::Expired,
            default => JobLifecycle::Active,
        };
    }

    public function screeningKey(): string
    {
        return hash('sha256', json_encode($this->screening_questions ?? [], JSON_THROW_ON_ERROR));
    }

    public function isPubliclyVisible(): bool
    {
        return $this->moderation_status === ModerationStatus::Approved
            && ! $this->is_draft && $this->archived_at === null && $this->paused_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isAvailable(): bool
    {
        return $this->status === JobStatus::Active && ! $this->isClosed() && $this->isPubliclyVisible();
    }

    public function isClosed(): bool
    {
        return $this->status === JobStatus::Closed || $this->closed_at !== null;
    }

    /** @param Builder<self> $query */
    public function scopeNotClosed(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), '!=', JobStatus::Closed)->whereNull($this->qualifyColumn('closed_at'));
    }

    public function acceptsApplications(?string $deadline): bool
    {
        return $this->isAvailable() && ($deadline === null || ! ApplicationDeadline::hasPassed($deadline));
    }

    /** @param Builder<self> $query */
    public function scopeAcceptsInternalApplications(Builder $query): void
    {
        $now = ApplicationDeadline::microseconds(now());
        $query->available()->whereDoesntHave('jobFormDetails', fn (Builder $form) => $form
            ->where(fn (Builder $unavailable) => $unavailable
                ->where('data->application->method', ApplicationMethod::External->value)
                ->orWhere('application_deadline_micros', '<', $now)));
    }

    /** Approved public jobs plus jobs the legacy owner may preview.
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $viewer): void
    {
        $companyId = $viewer?->isEmployer() && ! $viewer->isBlocked() ? $viewer->company?->getKey() : null;

        $query->where(fn (Builder $q) => $q
            ->publiclyVisible()->withDiscoverableEmployer()
            ->when($companyId !== null, fn (Builder $own) => $own->orWhere($this->qualifyColumn('company_id'), $companyId)));
    }

    /** @param Builder<self> $query */
    public function scopeInJobCategory(Builder $query, int $id): void
    {
        $query->inJobCategories([$id]);
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<int>|Builder<Category>  $ids
     */
    public function scopeInJobCategories(Builder $query, array|Builder $ids): void
    {
        $query->where(fn (Builder $matches) => $matches->whereIn($this->qualifyColumn('category_id'), $ids)
            ->orWhereIn($this->getQualifiedKeyName(), JobCategoryLink::query()->whereIn('category_id', $ids)->select('job_id')));
    }

    /** @param Builder<self> $query */
    public function scopeFilter(Builder $query, array $filters, bool $publicIndex = false): void
    {
        if ($filters['category_id'] ?? false) {
            $query->inJobCategory((int) $filters['category_id']);
        }

        if ($filters['type'] ?? false) {
            $query->where('job_type_id', $filters['type']);
        }

        if ($filters['search'] ?? false) {
            JobKeywords::apply($query, (string) $filters['search']);
        }
    }

    /** @return BelongsToMany<Category, $this, JobCategoryLink> */
    public function additionalCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, JobCategoryLink::class, 'job_id', 'category_id');
    }

    /** @return BelongsToMany<Skill, $this> */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, JobSkill::class, 'job_listing_id');
    }

    /**
     * Whether the user is the employer whose company posted this job.
     */
    public function isOwnedBy(?User $user): bool
    {
        $companyId = $user?->company?->getKey();

        return $companyId !== null && (int) $this->company_id === (int) $companyId;
    }

    /** @return MorphOne<MediaAttachment, $this> */
    public function coverImage(): MorphOne
    {
        return $this->morphOne(MediaAttachment::class, 'attachable')->where('slot', MediaAttachment::COVER);
    }
}
