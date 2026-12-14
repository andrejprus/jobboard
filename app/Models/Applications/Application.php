<?php

namespace App\Models\Applications;

use App\Enums\Applications\ApplicationStatus;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentNote;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Media\Concerns\HasRecruitmentDocuments;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * @property ApplicationStatus $status
 * @property ApplicationStatus|null $public_status
 * @property array<string,mixed>|null $cover_letter_document
 * @property-read int|null $assigned_to
 * @property-read string|null $stage_key
 * @property-read string|null $stage_changed_at
 * @property-read bool $avatar_visible
 * @property-read int $company_id
 * @property-read bool $api_has_resume
 * @property Carbon|null $withdrawn_at
 */
class Application extends Model
{
    use HasFactory;
    use HasRecruitmentDocuments;

    protected $guarded = ['id'];

    protected $hidden = ['resume_path', 'cover_letter_document'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'public_status' => ApplicationStatus::class,
            'withdrawn_at' => 'datetime',
            'screening_answers' => 'array',
            'cover_letter_document' => 'array',
        ];
    }

    public function recruitmentStatus(): ApplicationStatus
    {
        return $this->public_status ?? $this->status;
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<ApplicationStatus|string>  $statuses
     */
    public function scopeWhereRecruitmentStatuses(Builder $query, array $statuses, bool $hasCases = true): void
    {
        $query->where(fn (Builder $source) => $source
            ->where(fn (Builder $legacy) => $legacy->whereIn($this->qualifyColumn('status'), $statuses)
                ->when($hasCases, fn (Builder $withoutCase) => $withoutCase
                    ->whereDoesntHave('recruitmentCase', fn (Builder $case) => $case->whereNotNull('public_status'))))
            ->when($hasCases, fn (Builder $withCase) => $withCase
                ->orWhereHas('recruitmentCase', fn (Builder $case) => $case->whereIn('public_status', $statuses))));
    }

    public function scopeHiredOrPreviouslyHired(Builder $query): void
    {
        $query->where(fn (Builder $applications) => $applications
            ->where($this->qualifyColumn('status'), ApplicationStatus::Hired)
            ->when(Schema::hasTable((new RecruitmentStageTransition)->getTable()), fn (Builder $withHistory) => $withHistory
                ->orWhereRelation('stageTransitions', 'public_status', ApplicationStatus::Hired)));
    }

    /** @return HasMany<RecruitmentStageTransition, $this> */
    public function stageTransitions(): HasMany
    {
        return $this->hasMany(RecruitmentStageTransition::class);
    }

    /** @return HasMany<RecruitmentNote, $this> */
    public function recruitmentNotes(): HasMany
    {
        return $this->hasMany(RecruitmentNote::class);
    }

    /** @return HasOne<RecruitmentCase, $this> */
    public function recruitmentCase(): HasOne
    {
        $company = (new RecruitmentCase)->qualifyColumn('company_id');

        return $this->hasOne(RecruitmentCase::class)
            ->whereHas('application.job', fn (Builder $job) => $job
                ->whereColumn($job->getModel()->qualifyColumn('company_id'), $company));
    }

    /** @return HasOne<RecruitmentOffer, $this> */
    public function latestRecruitmentOffer(): HasOne
    {
        return $this->hasOne(RecruitmentOffer::class)->ofMany(['version' => 'max'], static fn (Builder $offers) => $offers
            ->whereHas('application.job', static fn (Builder $jobs) => $jobs->whereColumn('company_id', $offers->getModel()->qualifyColumn('company_id'))));
    }

    /** @return BelongsTo<JobListing, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ResumeVersion, $this> */
    public function resumeVersion(): BelongsTo
    {
        return $this->belongsTo(ResumeVersion::class);
    }
}
